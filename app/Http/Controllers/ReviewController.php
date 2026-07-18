<?php

namespace App\Http\Controllers;

use App\Models\Review;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;

class ReviewController extends Controller
{
    public function index()
    {
        return response()->json(
            Review::with([
                'resident',
                'dorm',
            ])->get()
        );
    }

    public function show($id)
    {
        $review = Review::with([
            'resident',
            'dorm',
        ])->find($id);

        if (!$review) {
            return response()->json([
                'message' => 'Review not found',
            ], 404);
        }

        return response()->json($review);
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'resident_id' => 'required|integer|exists:resident,resident_id',
            'dorm_id' => 'required|integer|exists:dorm,dorm_id',
            'rating' => 'required|integer|min:1|max:5',
            'review_comment' => 'nullable|string',
            'comment' => 'nullable|string',
            'review_status' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Review validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $reviewComment = $request->review_comment ?? $request->comment ?? '';

        $data = [
            'resident_id' => $request->resident_id,
            'dorm_id' => $request->dorm_id,
            'rating' => $request->rating,
            'review_comment' => $reviewComment,
        ];

        if (Schema::hasColumn('review', 'created_at')) {
            $data['created_at'] = now();
        }

        $review = Review::create($data);

        return response()->json([
            'message' => 'Review added successfully',
            'data' => $review->load([
                'resident',
                'dorm',
            ]),
        ], 201);
    }

    public function update(Request $request, $id)
    {
        $review = Review::find($id);

        if (!$review) {
            return response()->json([
                'message' => 'Review not found',
            ], 404);
        }

        $validator = Validator::make($request->all(), [
            'resident_id' => 'sometimes|required|integer|exists:resident,resident_id',
            'dorm_id' => 'sometimes|required|integer|exists:dorm,dorm_id',
            'rating' => 'sometimes|required|integer|min:1|max:5',
            'review_comment' => 'nullable|string',
            'comment' => 'nullable|string',
            'review_status' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Review update validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        if ($request->has('resident_id')) {
            $review->resident_id = $request->resident_id;
        }

        if ($request->has('dorm_id')) {
            $review->dorm_id = $request->dorm_id;
        }

        if ($request->has('rating')) {
            $review->rating = $request->rating;
        }

        if ($request->has('review_comment')) {
            $review->review_comment = $request->review_comment;
        }

        if ($request->has('comment')) {
            $review->review_comment = $request->comment;
        }

        $review->save();

        return response()->json([
            'message' => 'Review updated successfully',
            'data' => $review->load([
                'resident',
                'dorm',
            ]),
        ]);
    }

    public function destroy($id)
    {
        $review = Review::find($id);

        if (!$review) {
            return response()->json([
                'message' => 'Review not found',
            ], 404);
        }

        $review->delete();

        return response()->json([
            'message' => 'Review deleted successfully',
        ]);
    }
}