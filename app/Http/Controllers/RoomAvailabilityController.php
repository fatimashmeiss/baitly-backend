<?php

namespace App\Http\Controllers;

use App\Models\RoomAvailability;
use Illuminate\Http\Request;

class RoomAvailabilityController extends Controller
{
    public function index()
    {
        return RoomAvailability::with('room')->get();
    }

    public function show($id)
    {
        $availability = RoomAvailability::with('room')->find($id);

        if (!$availability) {
            return response()->json(['message' => 'Room availability not found'], 404);
        }

        return response()->json($availability);
    }

    public function store(Request $request)
    {
        $request->validate([
            'room_id' => 'required|exists:room,room_id',
            'available_date' => 'nullable|date',
            'status' => 'nullable|in:available,unavailable',
        ]);

        $availability = RoomAvailability::create($request->all());

        return response()->json([
            'message' => 'Room availability added successfully',
            'data' => $availability
        ], 201);
    }

    public function update(Request $request, $id)
    {
        $availability = RoomAvailability::find($id);

        if (!$availability) {
            return response()->json(['message' => 'Room availability not found'], 404);
        }

        $request->validate([
            'room_id' => 'sometimes|required|exists:room,room_id',
            'available_date' => 'nullable|date',
            'status' => 'nullable|in:available,unavailable',
        ]);

        $availability->update($request->all());

        return response()->json([
            'message' => 'Room availability updated successfully',
            'data' => $availability
        ]);
    }

    public function destroy($id)
    {
        $availability = RoomAvailability::find($id);

        if (!$availability) {
            return response()->json(['message' => 'Room availability not found'], 404);
        }

        $availability->delete();

        return response()->json(['message' => 'Room availability deleted successfully']);
    }
}