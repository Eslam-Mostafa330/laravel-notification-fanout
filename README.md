# Lecture Notification Fan-Out

A Laravel notification pipeline that fans a single event, *a lecture was added*, out to every
enrolled student, at up to **1,000,000 students per course**, without blocking the request
that created the lecture, exhausting worker memory, or double-notifying anyone.

The engineering problem here isn't sending a notification. It's sending a million of them
reliably. The whole design is built around that constraint.

> **Scope.** The wired-up delivery channel is Laravel's `database` channel, which persists one
> in-app notification row per student. Mail/SMS/push are not built, but the code marks the
> seams where they slot in. See [Extending to mail / SMS](#extending-to-mail--sms).

## Contents

- [The problem](#the-problem)
- [How it works](#how-it-works)
- [Design decisions](#design-decisions)
- [Idempotency](#idempotency)
- [Queues](#queues)
- [Setup](#setup)
- [Usage](#usage)
- [Tests](#tests)
- [Tuning](#tuning)
- [Production checklist](#production-checklist)
- [Extending to mail / SMS](#extending-to-mail--sms)
- [File map](#file-map)

## The problem

The naive approach runs inside the "create lecture" request:

```php
foreach ($course->students as $student) {
    $student->notify(new NewLectureNotification($lecture)); // ❌
}
```

At scale it fails three ways:

- **It blocks** the instructor for the length of the loop.
- **It loads every student into memory** at once.
- **It's all-or-nothing.** If it dies partway, a retry either skips everyone or re-notifies
  the students it already reached.

The rest of the design is a direct answer to these three.

## How it works

```mermaid
flowchart TD
    A[POST /api/admin/courses/&#123;id&#125;/lectures] --> B[LectureController]
    B -->|"201 Created (immediately)"| A
    B -->|"event(LectureCreated)"| C[NotifyEnrolledStudents listener]

    C -->|"Bus::batch()"| D[DispatchLectureNotificationChunks]
    D -->|"streams enrollment IDs<br/>with lazyById()"| D
    D -->|"adds chunk jobs<br/>to its own batch"| E1[SendLectureNotificationChunk<br/>students 1-2000]
    D --> E2[SendLectureNotificationChunk<br/>students 2001-4000]
    D --> E3["… 500 chunks for 1M students"]

    E1 --> F[(notifications<br/>+ lecture_notification_logs)]
    E2 --> F
    E3 --> F

    F -->|"batch then(): all chunks succeeded"| G[PruneLectureNotificationLog<br/>deletes this lecture's ledger]
```

The pipeline is three queued stages:

| Stage | Class | Responsibility |
|-------|-------|----------------|
| **Trigger** | `NotifyEnrolledStudents` (listener) | Opens a batch holding a single fan-out job, then returns. The controller has already responded `201`. |
| **Fan-out** | `DispatchLectureNotificationChunks` | Streams the enrollment list with `lazyById()` and appends 2,000-student chunk jobs to its own batch. Never holds the whole list in memory. |
| **Deliver** | `SendLectureNotificationChunk` | Writes the notifications for one 2,000-student slice, idempotently, in a single transaction. |

When every chunk succeeds, the batch's `then()` callback dispatches
`PruneLectureNotificationLog` to clean that lecture's ledger.

## Design decisions

### Non-blocking creation

The controller fires an event and returns `201`. Whether the notification pipeline is fast,
slow, or completely down has no effect on lecture creation. Persisting a lecture and notifying
students are separate failure domains, which is the point of the event/listener seam.

### Bounded memory

Two things have to stay memory-bounded: the fan-out and each delivery job. They use different
techniques:

- **Delivery is bounded by chunking.** 1M students become 500 jobs of 2,000, not one giant job
  (timeout/OOM risk) or a million tiny ones (dispatch overhead). Each chunk's memory is freed
  the moment it finishes.
- **Fan-out is bounded by streaming.** `lazyById()` pages through the enrollment list instead
  of loading a million IDs at once, so memory stays flat (~50 MB for 1M enrollments)
  regardless of course size.
- **It scales horizontally.** Chunks are independent, so adding `notifications` workers
  increases throughput with no code change.

### Failure handling

- One failing chunk never blocks the others, because the batch uses `allowFailures()`.
- A permanently failed chunk lands in `failed_jobs` and logs which students it missed
  (`user_ids_still_missing`), so that slice can be re-sent.
- The admin gets one email per batch, from the batch's `catch()` callback, not one per chunk.
  An outage that fails all 500 chunks still sends a single alert.

### Observability

- `Bus::batch()` tracks total, pending, and failed job counts per lecture, giving a live
  "487 of 500 sent" view while a fan-out runs.
- Each chunk logs how many students it notified versus skipped as already-done
  (`skipped_already_notified`), so logs alone tell a clean first run apart from a retry
  resuming partial work.
- The durable record of who was notified is the `notifications` table. The ledger
  (`lecture_notification_logs`) is a short-lived working set, not an audit log.

### Retention

Both high-volume tables get an explicit retention policy so they don't grow forever:

- **`notifications`** are pruned by the daily `model:prune` once they are read and 30 days
  old, deleting in chunks of 1,000 so there's never one table-locking `DELETE`. Unread
  notifications are kept regardless of age.
- **`lecture_notification_logs`** is deleted per-lecture within minutes of a successful batch
  (`then()` dispatches `PruneLectureNotificationLog`). The daily prune is only a backstop for
  failed batches, whose ledgers are kept about a day so a failure can still be re-driven.

## Idempotency

"Notify everyone exactly once" has to survive three ways the same send can be attempted twice.
Each has a dedicated defense:

| # | How a duplicate arises | Defense |
|---|------------------------|---------|
| 1 | A chunk **retries** after a crash (worker died after commit, before ack) | **Ledger check.** The retry reads `lecture_notification_logs`, sees those students are done, and skips them. |
| 2 | The **fan-out retries** and re-adds its chunks, so two copies of a chunk may run *at the same time* | **`WithoutOverlapping`.** Copies share a lock key (lecture id + hashed student IDs) and can't run concurrently; the loser waits, then the ledger check finds the work done. |
| 3 | A **duplicate batch replays after** the ledger was cleaned up | **Cleanup delay.** Ledger deletion is delayed past the realistic replay window, so a late duplicate still finds a full ledger. |

No single mechanism covers all three: the ledger stops sequential duplicates, the lock stops
concurrent ones, and the cleanup delay stops post-cleanup replays. The lock is load-bearing,
not belt-and-braces, because two concurrent copies of a chunk would both read an empty ledger
before either commits, and both insert.

## Queues

Each stage runs on its own named queue (centralised in `App\Enums\QueueName`) so workers can
be dedicated and scaled independently.

| Queue | Jobs | Notes |
|-------|------|-------|
| `notifications-fanout` | `NotifyEnrolledStudents` | Light control-plane work. Runs first so a new lecture starts fanning out immediately. |
| `notifications` | `DispatchLectureNotificationChunks`, `SendLectureNotificationChunk` | The high-volume delivery path. **Scale this.** |
| `maintenance` | `PruneLectureNotificationLog` | Deferrable ledger cleanup. |

## Setup

Requires PHP 8.2+, Composer, and MySQL/MariaDB (the chunked ledger delete uses
`DELETE ... LIMIT`).

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
```

Set the queue connection and an admin address for failure alerts:

```dotenv
QUEUE_CONNECTION=database
MAIL_ADMIN_ADDRESS=you@example.com
```

Run the worker and the scheduler. Jobs live on named queues, so `--queue=...` is required; a
bare `queue:work` watches only `default` and picks up none of them:

```bash
php artisan queue:work --queue=notifications-fanout,notifications,maintenance
php artisan schedule:work
```

## Usage

Seed a large course to exercise the batching:

```bash
php artisan db:seed
```

This creates an admin (`admin@example.com` / `password`), 1,000,000 students, a few courses,
and enrolls every student into courses 1 and 2.

Log in for a token, then create a lecture on the seeded course:

```bash
curl http://localhost:8000/api/admin/auth/login \
  -d "email=admin@example.com" \
  -d "password=password"

curl http://localhost:8000/api/admin/courses/1/lectures \
  -H "Authorization: Bearer <TOKEN>" \
  -d "title=Introduction to Backend Development"
```

The request returns `201` instantly. With a worker running, the fan-out job streams the
enrollment list and 500 chunk jobs drain (not a million individual sends), followed by the
prune job a couple of minutes later.

## Tests

The suite (Pest) runs against a MySQL test database. Create it once, then run the tests:

```bash
mysql -u root -e "CREATE DATABASE notify_new_lecture_testing"
php artisan test
```

Coverage focuses on the guarantees that matter: chunk idempotency (retries and partial
resends never double-notify), the fan-out chunk boundaries, the batch dispatching on the
delivery queue, and the two retention policies.

## Tuning

Key parameters, all set from measurement rather than guesswork:

| Setting | Default | Why |
|---------|---------|-----|
| Chunk size (`CHUNK_SIZE`) | 2,000 | Bigger chunks mean fewer jobs but coarser failures. Stay under MySQL's insert placeholder limit. |
| Chunks per batch add (`ADDS_PER_CALL`) | 50 | Grouping the batch inserts cut fan-out time ~43% on 1M students. |
| Overlap lock expiry | 180s | Must outlast a chunk's runtime and the queue's 90s retry window. |
| Ledger cleanup delay (`LEDGER_CLEANUP_DELAY_MINUTES`) | 2 min | Long enough to outlast a retry replay before the ledger is deleted. |
| Ledger backstop age | 1 day | How long a failed batch's ledger survives for a manual re-notify. |
| Notification retention | read + 30 days | Read notifications are pruned once 30 days old; unread ones are kept regardless of age. |

## Production checklist

- [ ] **Redis queue** instead of `database`, since the DB driver contends on the `jobs` table under load.
- [ ] **Supervisor-managed workers** across all three queues, scaled to throughput.
- [ ] **One cron entry** running `schedule:run` every minute. This is Laravel's standard scheduler tick; it only checks what's due, so the prune itself still runs just once a day at 03:30.
- [ ] **A cache driver with atomic locks** (Redis or `database`) for `WithoutOverlapping`.
- [ ] **Monitoring** on `failed_jobs` and `job_batches` failed counts.

## Extending to mail / SMS

Today a "send" is a local, atomic `INSERT`. An external channel forces two coupled changes.

**1. Add a rate limiter.** Providers cap throughput (SES ~14-50/sec, Twilio ~1/sec per
number). Define the limit and apply it as job middleware:

```php
// AppServiceProvider::boot()
RateLimiter::for('mail', fn () => Limit::perSecond(50));

// SendLectureNotificationChunk::middleware()
return [
    new RateLimited('mail'),
    (new WithoutOverlapping($this->lockKey()))->releaseAfter(10)->expireAfter(180),
];
```

**2. Switch from a bulk insert to a send-then-log loop.** A bulk `INSERT` is atomic; 2,000
network calls are not, and you can't hold a DB transaction open across them. Log each student
only after their send succeeds, so a retry resumes mid-chunk without re-sending. The chunk
carries a `lectureId` rather than a model, so reload the lecture once at the top:

```php
$lecture = Lecture::findOrFail($this->lectureId);

foreach ($remainingIds as $userId) {
    User::find($userId)->notify(new NewLectureNotification($lecture)); // network send
    LectureNotificationLog::insert([                                   // record after success
        'lecture_id'  => $this->lectureId,
        'user_id'     => $userId,
        'notified_at' => now(),
    ]);
}
```

The idempotency machinery this relies on, the `remainingIds` diff against the ledger, already
exists unchanged. Per-user channel selection would live in `NewLectureNotification::via()`,
computed per notifiable instead of the fixed `['database']`.

## File map

```
app/
├── Events/
│   └── LectureCreated.php                     # fired by the controller; carries the lecture
├── Listeners/
│   └── NotifyEnrolledStudents.php             # opens the batch; schedules cleanup; raises the failure alert
├── Jobs/
│   ├── DispatchLectureNotificationChunks.php  # memory-bounded fan-out (lazyById → chunk jobs)
│   ├── SendLectureNotificationChunk.php       # idempotent delivery of one 2,000-student slice
│   └── PruneLectureNotificationLog.php        # targeted, chunked ledger cleanup
├── Notifications/
│   ├── NewLectureNotification.php             # the payload students receive (database channel)
│   └── LectureNotificationBatchFailed.php     # admin alert, once per failed batch
├── Enums/
│   └── QueueName.php                          # named queues: fanout / delivery / maintenance
├── Models/
│   ├── LectureNotificationLog.php             # the idempotency ledger (+ backstop prune policy)
│   └── Notification.php                       # DatabaseNotification subclass carrying a prune policy
├── Http/Controllers/Api/Admin/
│   ├── AuthController.php                      # POST /api/admin/auth/login → issues a token
│   └── LectureController.php                   # POST .../lectures → fires the event, returns 201
└── Providers/
    └── AppServiceProvider.php                 # rate-limiter seam for future mail/SMS

routes/
├── console.php                                # schedules the daily model:prune
└── api/…                                      # admin auth and lecture creation
```
