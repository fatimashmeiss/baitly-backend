<?php

namespace App\Http\Controllers;

use App\Models\RoomFacility;
use Illuminate\Http\Request;

class RoomFacilityController extends Controller
{
    public function index()
    {
        return RoomFacility::with(['room', 'facility'])->get();
    }

    public function show($room_id, $facility_id)
    {
        $roomFacility = RoomFacility::with(['room', 'facility'])
            ->where('room_id', $room_id)
            ->where('facility_id', $facility_id)
            ->first();

        if (!$roomFacility) {
            return response()->json(['message' => 'Room facility not found'], 404);
        }

        return response()->json($roomFacility);
    }

    public function store(Request $request)
    {
        $request->validate([
            'room_id' => 'required|exists:room,room_id',
            'facility_id' => 'required|exists:facility,facility_id',
        ]);

        $exists = RoomFacility::where('room_id', $request->room_id)
            ->where('facility_id', $request->facility_id)
            ->first();

        if ($exists) {
            return response()->json(['message' => 'This facility is already assigned to this room'], 409);
        }

        $roomFacility = RoomFacility::create($request->all());

        return response()->json([
            'message' => 'Facility assigned to room successfully',
            'data' => $roomFacility
        ], 201);
    }

    public function destroy($room_id, $facility_id)
    {
        $roomFacility = RoomFacility::where('room_id', $room_id)
            ->where('facility_id', $facility_id)
            ->first();

        if (!$roomFacility) {
            return response()->json(['message' => 'Room facility not found'], 404);
        }

        $roomFacility->delete();

        return response()->json(['message' => 'Facility removed from room successfully']);
    }
}