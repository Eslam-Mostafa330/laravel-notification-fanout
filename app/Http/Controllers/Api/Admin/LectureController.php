<?php

namespace App\Http\Controllers\Api\Admin;

use App\Events\LectureCreated;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CreateLectureRequest;
use App\Http\Resources\Admin\Course\LectureResource;
use App\Models\Course;
use Illuminate\Http\JsonResponse;

class LectureController extends Controller
{
    /**
     * Creates a lecture and dispatches an event to trigger any
     * post-creation actions, such as notifying enrolled students.
     */
    public function store(CreateLectureRequest $request, Course $course): JsonResponse
    {
        $data = $request->validated();

        $lecture = $course->lectures()->create($data);

        event(new LectureCreated($lecture));

        $lecture->load('course:id,title');

        return response()->json(new LectureResource($lecture), 201);
    }
}
