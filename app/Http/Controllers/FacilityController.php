<?php

namespace App\Http\Controllers;

use App\Models\Facility;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class FacilityController extends Controller
{
    public function index()
    {
        return response()->json(
            Facility::with([
                'rooms',
            ])->get()
        );
    }

    public function show($id)
    {
        $facility = Facility::with([
            'rooms',
        ])->find($id);

        if (!$facility) {
            return response()->json([
                'message' => 'Facility not found',
            ], 404);
        }

        return response()->json($facility);
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'facility_name' => 'required|string|max:100',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Facility validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $facility = Facility::create([
            'facility_name' => $request->facility_name,
        ]);

        return response()->json([
            'message' => 'Facility added successfully',
            'data' => $facility->load([
                'rooms',
            ]),
        ], 201);
    }

    public function update(Request $request, $id)
    {
        $facility = Facility::find($id);

        if (!$facility) {
            return response()->json([
                'message' => 'Facility not found',
            ], 404);
        }

        $validator = Validator::make($request->all(), [
            'facility_name' => 'sometimes|required|string|max:100',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Facility update validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        if ($request->has('facility_name')) {
            $facility->facility_name = $request->facility_name;
        }

        $facility->save();

        return response()->json([
            'message' => 'Facility updated successfully',
            'data' => $facility->load([
                'rooms',
            ]),
        ]);
    }

    public function destroy($id)
    {
        $facility = Facility::find($id);

        if (!$facility) {
            return response()->json([
                'message' => 'Facility not found',
            ], 404);
        }

        $facility->delete();

        return response()->json([
            'message' => 'Facility deleted successfully',
        ]);
    }
}