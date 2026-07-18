<?php

namespace App\Http\Controllers;

use App\Models\Room;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class RoomController extends Controller
{
    public function index()
    {
        return response()->json(
            Room::with([
                'dorm',
                'bookings',
                'availabilities',
                'facilities',
                'images',
            ])->get()
        );
    }

    public function show($id)
    {
        $room = Room::with([
            'dorm',
            'bookings',
            'availabilities',
            'facilities',
            'images',
        ])->find($id);

        if (!$room) {
            return response()->json([
                'message' => 'Room not found',
            ], 404);
        }

        return response()->json($room);
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'dorm_id' => 'required|integer|exists:dorm,dorm_id',
            'room_number' => 'required|string|max:20',
            'room_type' => 'nullable|string|max:50',
            'room_capacity' => 'nullable|integer|min:1',
            'current_occupancy' => 'nullable|integer|min:0',
            'occupancy_limit' => 'nullable|integer|min:1',
            'room_price' => 'nullable|numeric|min:0',
            'availability_status' => 'nullable|string|max:50',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Room validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $roomCapacity = (int) ($request->room_capacity ?? 1);
        $occupancyLimit = (int) ($request->occupancy_limit ?? $roomCapacity);
        $currentOccupancy = (int) ($request->current_occupancy ?? 0);

        if ($occupancyLimit > $roomCapacity) {
            return response()->json([
                'message' => 'Room validation failed',
                'errors' => [
                    'occupancy_limit' => [
                        'Occupancy limit cannot be greater than room capacity.',
                    ],
                ],
            ], 422);
        }

        if ($currentOccupancy > $occupancyLimit) {
            return response()->json([
                'message' => 'Room validation failed',
                'errors' => [
                    'current_occupancy' => [
                        'Current occupancy cannot be greater than occupancy limit.',
                    ],
                ],
            ], 422);
        }

        $availabilityStatus = $this->normalizeAvailabilityStatus(
            $request->availability_status ?? 'Available',
            $currentOccupancy,
            $occupancyLimit
        );

        $room = Room::create([
            'dorm_id' => $request->dorm_id,
            'room_number' => $request->room_number,
            'room_type' => $request->room_type ?? 'Single Room',
            'room_capacity' => $roomCapacity,
            'current_occupancy' => $currentOccupancy,
            'occupancy_limit' => $occupancyLimit,
            'room_price' => $request->room_price ?? 0,
            'availability_status' => $availabilityStatus,
        ]);

        return response()->json([
            'message' => 'Room added successfully',
            'data' => $room->load([
                'dorm',
                'bookings',
                'availabilities',
                'facilities',
                'images',
            ]),
        ], 201);
    }

    public function update(Request $request, $id)
    {
        $room = Room::find($id);

        if (!$room) {
            return response()->json([
                'message' => 'Room not found',
            ], 404);
        }

        $validator = Validator::make($request->all(), [
            'dorm_id' => 'sometimes|required|integer|exists:dorm,dorm_id',
            'room_number' => 'sometimes|required|string|max:20',
            'room_type' => 'nullable|string|max:50',
            'room_capacity' => 'nullable|integer|min:1',
            'current_occupancy' => 'nullable|integer|min:0',
            'occupancy_limit' => 'nullable|integer|min:1',
            'room_price' => 'nullable|numeric|min:0',
            'availability_status' => 'nullable|string|max:50',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Room update validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $roomCapacity = (int) ($request->room_capacity ?? $room->room_capacity ?? 1);
        $occupancyLimit = (int) ($request->occupancy_limit ?? $room->occupancy_limit ?? $roomCapacity);
        $currentOccupancy = (int) ($request->current_occupancy ?? $room->current_occupancy ?? 0);

        if ($occupancyLimit > $roomCapacity) {
            return response()->json([
                'message' => 'Room update validation failed',
                'errors' => [
                    'occupancy_limit' => [
                        'Occupancy limit cannot be greater than room capacity.',
                    ],
                ],
            ], 422);
        }

        if ($currentOccupancy > $occupancyLimit) {
            return response()->json([
                'message' => 'Room update validation failed',
                'errors' => [
                    'current_occupancy' => [
                        'Current occupancy cannot be greater than occupancy limit.',
                    ],
                ],
            ], 422);
        }

        if ($request->has('dorm_id')) {
            $room->dorm_id = $request->dorm_id;
        }

        if ($request->has('room_number')) {
            $room->room_number = $request->room_number;
        }

        if ($request->has('room_type')) {
            $room->room_type = $request->room_type ?? 'Single Room';
        }

        if ($request->has('room_capacity')) {
            $room->room_capacity = $roomCapacity;
        }

        if ($request->has('current_occupancy')) {
            $room->current_occupancy = $currentOccupancy;
        }

        if ($request->has('occupancy_limit')) {
            $room->occupancy_limit = $occupancyLimit;
        }

        if ($request->has('room_price')) {
            $room->room_price = $request->room_price ?? 0;
        }

        $shouldRecalculateStatus =
            $request->has('availability_status') ||
            $request->has('current_occupancy') ||
            $request->has('occupancy_limit') ||
            $request->has('room_capacity');

        if ($shouldRecalculateStatus) {
            $incomingStatus = $request->has('availability_status')
                ? $request->availability_status
                : 'Available';

            $room->availability_status = $this->normalizeAvailabilityStatus(
                $incomingStatus,
                $currentOccupancy,
                $occupancyLimit
            );
        }

        $room->save();

        return response()->json([
            'message' => 'Room updated successfully',
            'data' => $room->load([
                'dorm',
                'bookings',
                'availabilities',
                'facilities',
                'images',
            ]),
        ]);
    }

    public function destroy($id)
    {
        $room = Room::find($id);

        if (!$room) {
            return response()->json([
                'message' => 'Room not found',
            ], 404);
        }

        $room->delete();

        return response()->json([
            'message' => 'Room deleted successfully',
        ]);
    }

    private function normalizeAvailabilityStatus($status, $currentOccupancy, $occupancyLimit)
    {
        $currentOccupancy = (int) $currentOccupancy;
        $occupancyLimit = (int) $occupancyLimit;

        if ($occupancyLimit > 0 && $currentOccupancy >= $occupancyLimit) {
            return 'Full';
        }

        $value = strtolower(trim((string) $status));

        if (
            $value === 'full' ||
            $value === 'unavailable' ||
            $value === 'not available'
        ) {
            return 'Full';
        }

        return 'Available';
    }
}