<?php

namespace App\Http\Controllers;

use App\Models\Admin;
use App\Models\Booking;
use App\Models\Resident;
use App\Models\Room;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;

class BookingController extends Controller
{
    public function index(Request $request)
    {
        $sort = strtolower((string) $request->query('sort', 'newest'));
        $direction = $sort === 'oldest' ? 'asc' : 'desc';

        $query = Booking::with([
            'resident',
            'room.dorm.images',
            'admin',
            'documents',
            'document',
            'payments',
            'payment',
            'maintenanceRequests',
        ]);

        if (Schema::hasColumn('booking', 'created_at')) {
            $query->orderBy('created_at', $direction);
        }

        $query->orderBy('booking_id', $direction);

        return response()->json($query->get());
    }

    public function show($id)
    {
        $booking = Booking::with([
            'resident',
            'room.dorm.images',
            'admin',
            'documents',
            'document',
            'payments',
            'payment',
            'maintenanceRequests',
        ])->find($id);

        if (!$booking) {
            return response()->json([
                'message' => 'Booking not found',
            ], 404);
        }

        return response()->json($booking);
    }

    public function checkAvailability(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'room_id' => 'required|integer|exists:room,room_id',
            'check_in_date' => 'required|date',
            'check_out_date' => 'required|date|after:check_in_date',
            'ignore_booking_id' => 'nullable|integer|exists:booking,booking_id',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Availability validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $availability = $this->checkRoomAvailabilityForDates(
            $request->room_id,
            $request->check_in_date,
            $request->check_out_date,
            $request->ignore_booking_id
        );

        return response()->json([
            'message' => $availability['message'],
            'available' => $availability['available'],
            'capacity' => $availability['capacity'],
            'approved_overlap_count' => $availability['approved_overlap_count'],
            'unavailable_ranges' => $availability['unavailable_ranges'],
        ], $availability['available'] ? 200 : 422);
    }

    public function getRoomUnavailableRanges(Request $request, $roomId)
    {
        $room = Room::find($roomId);

        if (!$room) {
            return response()->json([
                'message' => 'Room not found.',
            ], 404);
        }

        $from = $request->query('from') ?: now()->toDateString();
        $to = $request->query('to') ?: now()->addMonths(6)->toDateString();

        if (Carbon::parse($to)->lte(Carbon::parse($from))) {
            $to = Carbon::parse($from)->addMonths(6)->toDateString();
        }

        $availability = $this->checkRoomAvailabilityForDates(
            $roomId,
            $from,
            $to,
            null
        );

        return response()->json([
            'message' => 'Room unavailable ranges loaded successfully.',
            'room_id' => (int) $roomId,
            'capacity' => $availability['capacity'],
            'unavailable_ranges' => $availability['unavailable_ranges'],
        ]);
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'resident_id' => 'required|integer|exists:resident,resident_id',
            'room_id' => 'required|integer|exists:room,room_id',
            'check_in_date' => 'required|date',
            'check_out_date' => 'required|date|after:check_in_date',
            'total_price' => 'required|numeric|min:0',
            'booking_status' => 'nullable|string|in:pending,approved,rejected,cancelled',
            'admin_note' => 'nullable|string',
            'admin_id' => 'nullable|integer|exists:admin,admin_id',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Booking validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            $booking = DB::transaction(function () use ($request) {
                $eligibility = $this->checkResidentDormEligibility(
                    $request->resident_id,
                    $request->room_id
                );

                if (!$eligibility['allowed']) {
                    throw new \Exception($eligibility['message']);
                }

                $firstAdminId = Admin::query()->value('admin_id');

                $bookingStatus = $this->normalizeBookingStatus(
                    $request->booking_status ?? 'pending'
                );

                if ($bookingStatus === 'pending' || $bookingStatus === 'approved') {
                    $availability = $this->checkRoomAvailabilityForDates(
                        $request->room_id,
                        $request->check_in_date,
                        $request->check_out_date
                    );

                    if (!$availability['available']) {
                        throw new \Exception($availability['message']);
                    }
                }

                $booking = Booking::create([
                    'resident_id' => $request->resident_id,
                    'room_id' => $request->room_id,
                    'check_in_date' => $request->check_in_date,
                    'check_out_date' => $request->check_out_date,
                    'total_price' => $request->total_price,
                    'booking_status' => $bookingStatus,
                    'admin_note' => $request->admin_note,
                    'created_at' => now(),
                    'admin_id' => $request->admin_id ?? $firstAdminId,
                ]);

                if ($bookingStatus === 'approved') {
                    $this->increaseRoomOccupancy($booking->room_id);
                }

                return $booking;
            });

            return response()->json([
                'message' => 'Booking added successfully',
                'data' => $booking->load([
                    'resident',
                    'room.dorm.images',
                    'admin',
                    'documents',
                    'document',
                    'payments',
                    'payment',
                    'maintenanceRequests',
                ]),
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'message' => $e->getMessage() ?: 'Could not create booking',
            ], 422);
        }
    }

    public function update(Request $request, $id)
    {
        $booking = Booking::find($id);

        if (!$booking) {
            return response()->json([
                'message' => 'Booking not found',
            ], 404);
        }

        $validator = Validator::make($request->all(), [
            'resident_id' => 'sometimes|required|integer|exists:resident,resident_id',
            'room_id' => 'sometimes|required|integer|exists:room,room_id',
            'check_in_date' => 'sometimes|required|date',
            'check_out_date' => 'sometimes|required|date',
            'total_price' => 'sometimes|required|numeric|min:0',
            'booking_status' => 'sometimes|required|string|in:pending,approved,rejected,cancelled',
            'admin_note' => 'nullable|string',
            'admin_id' => 'nullable|integer|exists:admin,admin_id',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Booking update validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            $booking = DB::transaction(function () use ($request, $booking) {
                $oldStatus = $this->normalizeBookingStatus($booking->booking_status);
                $oldRoomId = $booking->room_id;

                $newResidentId = $request->has('resident_id')
                    ? $request->resident_id
                    : $booking->resident_id;

                $newStatus = $request->has('booking_status')
                    ? $this->normalizeBookingStatus($request->booking_status)
                    : $oldStatus;

                $newRoomId = $request->has('room_id')
                    ? $request->room_id
                    : $oldRoomId;

                $newCheckInDate = $request->has('check_in_date')
                    ? $request->check_in_date
                    : $booking->check_in_date;

                $newCheckOutDate = $request->has('check_out_date')
                    ? $request->check_out_date
                    : $booking->check_out_date;

                if (Carbon::parse($newCheckOutDate)->lte(Carbon::parse($newCheckInDate))) {
                    throw new \Exception('Check-out date must be after check-in date.');
                }

                $eligibility = $this->checkResidentDormEligibility(
                    $newResidentId,
                    $newRoomId
                );

                if (!$eligibility['allowed']) {
                    throw new \Exception($eligibility['message']);
                }

                if ($newStatus === 'pending' || $newStatus === 'approved') {
                    $availability = $this->checkRoomAvailabilityForDates(
                        $newRoomId,
                        $newCheckInDate,
                        $newCheckOutDate,
                        $booking->booking_id
                    );

                    if (!$availability['available']) {
                        throw new \Exception($availability['message']);
                    }
                }

                $isApprovingNow = $oldStatus !== 'approved' && $newStatus === 'approved';
                $isRemovingApproval = $oldStatus === 'approved' && $newStatus !== 'approved';
                $isApprovedRoomChange =
                    $oldStatus === 'approved' &&
                    $newStatus === 'approved' &&
                    (int) $oldRoomId !== (int) $newRoomId;

                $allowedFields = [
                    'resident_id',
                    'room_id',
                    'check_in_date',
                    'check_out_date',
                    'total_price',
                    'booking_status',
                    'admin_note',
                    'admin_id',
                ];

                foreach ($allowedFields as $field) {
                    if ($request->has($field)) {
                        if ($field === 'booking_status') {
                            $booking->$field = $this->normalizeBookingStatus($request->$field);
                        } else {
                            $booking->$field = $request->$field;
                        }
                    }
                }

                $booking->save();

                if ($isApprovingNow) {
                    $this->increaseRoomOccupancy($newRoomId);
                }

                if ($isRemovingApproval) {
                    $this->decreaseRoomOccupancy($oldRoomId);
                }

                if ($isApprovedRoomChange) {
                    $this->decreaseRoomOccupancy($oldRoomId);
                    $this->increaseRoomOccupancy($newRoomId);
                }

                return $booking;
            });

            return response()->json([
                'message' => 'Booking updated successfully',
                'data' => $booking->load([
                    'resident',
                    'room.dorm.images',
                    'admin',
                    'documents',
                    'document',
                    'payments',
                    'payment',
                    'maintenanceRequests',
                ]),
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => $e->getMessage() ?: 'Could not update booking',
            ], 422);
        }
    }

    public function destroy($id)
    {
        $booking = Booking::find($id);

        if (!$booking) {
            return response()->json([
                'message' => 'Booking not found',
            ], 404);
        }

        DB::transaction(function () use ($booking) {
            if ($this->normalizeBookingStatus($booking->booking_status) === 'approved') {
                $this->decreaseRoomOccupancy($booking->room_id);
            }

            $booking->delete();
        });

        return response()->json([
            'message' => 'Booking deleted successfully',
        ]);
    }

    private function checkResidentDormEligibility($residentId, $roomId)
    {
        $resident = Resident::find($residentId);
        $room = Room::with('dorm')->find($roomId);

        if (!$resident) {
            return [
                'allowed' => false,
                'message' => 'Resident not found.',
            ];
        }

        if (!$room || !$room->dorm) {
            return [
                'allowed' => false,
                'message' => 'Dorm information for this room was not found.',
            ];
        }

        $residentRole = $this->normalizeResidentRole($resident);
        $dormEligibility = $this->normalizeDormEligibility(
            $room->dorm->eligibility_requirements ?? ''
        );

        if ($dormEligibility === 'both') {
            return [
                'allowed' => true,
                'message' => 'Resident is eligible for this dorm.',
            ];
        }

        if ($residentRole === $dormEligibility) {
            return [
                'allowed' => true,
                'message' => 'Resident is eligible for this dorm.',
            ];
        }

        return [
            'allowed' => false,
            'message' =>
                'This dorm is not available for your account type. Your account type is ' .
                ucfirst($residentRole) .
                ', while this dorm accepts: ' .
                $this->getReadableEligibility($dormEligibility) .
                '.',
        ];
    }

    private function normalizeResidentRole(Resident $resident)
    {
        $value = strtolower(trim((string) (
            $resident->user_type ??
            $resident->role ??
            $resident->type ??
            'student'
        )));

        if (str_contains($value, 'employee')) {
            return 'employee';
        }

        return 'student';
    }

    private function normalizeDormEligibility($eligibility)
    {
        $value = strtolower(trim((string) $eligibility));

        if ($value === '') {
            return 'both';
        }

        if (
            str_contains($value, 'both') ||
            str_contains($value, 'all') ||
            str_contains($value, 'student and employee') ||
            str_contains($value, 'students and employees') ||
            (str_contains($value, 'student') && str_contains($value, 'employee'))
        ) {
            return 'both';
        }

        if (str_contains($value, 'employee') || str_contains($value, 'work')) {
            return 'employee';
        }

        if (str_contains($value, 'student') || str_contains($value, 'university')) {
            return 'student';
        }

        return 'both';
    }

    private function getReadableEligibility($eligibility)
    {
        if ($eligibility === 'student') {
            return 'Students Only';
        }

        if ($eligibility === 'employee') {
            return 'Employees Only';
        }

        return 'Students and Employees';
    }

    private function checkRoomAvailabilityForDates(
        $roomId,
        $checkInDate,
        $checkOutDate,
        $ignoreBookingId = null
    ) {
        $room = Room::find($roomId);

        if (!$room) {
            return [
                'available' => false,
                'message' => 'Room not found.',
                'capacity' => 0,
                'approved_overlap_count' => 0,
                'unavailable_ranges' => [],
            ];
        }

        $capacity = $this->getRoomCapacity($room);

        $overlappingApprovedBookingsQuery = Booking::query()
            ->where('room_id', $roomId)
            ->whereRaw('LOWER(booking_status) = ?', ['approved'])
            ->whereDate('check_in_date', '<', $checkOutDate)
            ->whereDate('check_out_date', '>', $checkInDate);

        if ($ignoreBookingId) {
            $overlappingApprovedBookingsQuery->where('booking_id', '!=', $ignoreBookingId);
        }

        $overlappingApprovedBookings = $overlappingApprovedBookingsQuery
            ->orderBy('check_in_date')
            ->get();

        $availabilityWindow = $this->getAvailabilityWindowFromBookings(
            $overlappingApprovedBookings,
            $checkInDate,
            $checkOutDate
        );

        $unavailableRanges = $this->getUnavailableRangesFromBookings(
            $overlappingApprovedBookings,
            $capacity,
            $availabilityWindow['from'],
            $availabilityWindow['to']
        );

        $selectedDateUnavailableRanges = $this->filterRangesThatOverlapSelectedDates(
            $unavailableRanges,
            $checkInDate,
            $checkOutDate
        );

        if (count($selectedDateUnavailableRanges) > 0) {
            return [
                'available' => false,
                'message' => $this->buildUnavailableMessage($selectedDateUnavailableRanges),
                'capacity' => $capacity,
                'approved_overlap_count' => $overlappingApprovedBookings->count(),
                'unavailable_ranges' => $selectedDateUnavailableRanges,
            ];
        }

        return [
            'available' => true,
            'message' => 'This room has available bed capacity during the selected dates.',
            'capacity' => $capacity,
            'approved_overlap_count' => $overlappingApprovedBookings->count(),
            'unavailable_ranges' => [],
        ];
    }

    private function getAvailabilityWindowFromBookings($approvedBookings, $checkInDate, $checkOutDate)
    {
        if ($approvedBookings->count() === 0) {
            return [
                'from' => $checkInDate,
                'to' => $checkOutDate,
            ];
        }

        $earliestStart = Carbon::parse($checkInDate)->startOfDay();
        $latestEnd = Carbon::parse($checkOutDate)->startOfDay();

        foreach ($approvedBookings as $booking) {
            $bookingStart = Carbon::parse($booking->check_in_date)->startOfDay();
            $bookingEnd = Carbon::parse($booking->check_out_date)->startOfDay();

            if ($bookingStart->lt($earliestStart)) {
                $earliestStart = $bookingStart;
            }

            if ($bookingEnd->gt($latestEnd)) {
                $latestEnd = $bookingEnd;
            }
        }

        return [
            'from' => $earliestStart->toDateString(),
            'to' => $latestEnd->toDateString(),
        ];
    }

    private function getUnavailableRangesFromBookings($approvedBookings, $capacity, $checkInDate, $checkOutDate)
    {
        $checkIn = Carbon::parse($checkInDate)->startOfDay();
        $checkOut = Carbon::parse($checkOutDate)->startOfDay();

        $unavailableRanges = [];
        $rangeStart = null;

        $currentDay = $checkIn->copy();

        while ($currentDay->lt($checkOut)) {
            $activeBookingsForDay = $approvedBookings->filter(function ($booking) use ($currentDay) {
                $bookingCheckIn = Carbon::parse($booking->check_in_date)->startOfDay();
                $bookingCheckOut = Carbon::parse($booking->check_out_date)->startOfDay();

                return $bookingCheckIn->lte($currentDay) && $bookingCheckOut->gt($currentDay);
            })->count();

            $isFullForDay = $activeBookingsForDay >= $capacity;

            if ($isFullForDay && !$rangeStart) {
                $rangeStart = $currentDay->copy();
            }

            if (!$isFullForDay && $rangeStart) {
                $unavailableRanges[] = [
                    'from' => $rangeStart->toDateString(),
                    'to' => $currentDay->toDateString(),
                ];

                $rangeStart = null;
            }

            $currentDay->addDay();
        }

        if ($rangeStart) {
            $unavailableRanges[] = [
                'from' => $rangeStart->toDateString(),
                'to' => $checkOut->toDateString(),
            ];
        }

        return $unavailableRanges;
    }

    private function filterRangesThatOverlapSelectedDates(array $unavailableRanges, $checkInDate, $checkOutDate)
    {
        $selectedCheckIn = Carbon::parse($checkInDate)->startOfDay();
        $selectedCheckOut = Carbon::parse($checkOutDate)->startOfDay();

        return collect($unavailableRanges)->filter(function ($range) use ($selectedCheckIn, $selectedCheckOut) {
            $rangeFrom = Carbon::parse($range['from'])->startOfDay();
            $rangeTo = Carbon::parse($range['to'])->startOfDay();

            return $rangeFrom->lt($selectedCheckOut) && $rangeTo->gt($selectedCheckIn);
        })->values()->toArray();
    }

    private function buildUnavailableMessage(array $unavailableRanges)
    {
        $rangesText = collect($unavailableRanges)->map(function ($range) {
            return Carbon::parse($range['from'])->format('d M Y') .
                ' to ' .
                Carbon::parse($range['to'])->format('d M Y');
        })->implode(', ');

        return 'The selected dates overlap with a fully booked period for this room. Booked from ' .
            $rangesText .
            '. Please choose dates outside this period.';
    }

    private function getRoomCapacity(Room $room)
    {
        $capacity = (int) ($room->occupancy_limit ?? $room->room_capacity ?? 1);

        if ($capacity <= 0) {
            return 1;
        }

        return $capacity;
    }

    private function normalizeBookingStatus($status)
    {
        return strtolower(trim((string) ($status ?: 'pending')));
    }

    private function increaseRoomOccupancy($roomId)
    {
        $room = Room::find($roomId);

        if (!$room) {
            return;
        }

        $currentOccupancy = (int) ($room->current_occupancy ?? 0);
        $occupancyLimit = $this->getRoomCapacity($room);

        if ($currentOccupancy < $occupancyLimit) {
            $room->current_occupancy = $currentOccupancy + 1;
        }

        $this->updateRoomAvailabilityStatus($room);
    }

    private function decreaseRoomOccupancy($roomId)
    {
        $room = Room::find($roomId);

        if (!$room) {
            return;
        }

        $currentOccupancy = (int) ($room->current_occupancy ?? 0);

        $room->current_occupancy = max(0, $currentOccupancy - 1);

        $this->updateRoomAvailabilityStatus($room);
    }

    private function updateRoomAvailabilityStatus(Room $room)
    {
        $currentOccupancy = (int) ($room->current_occupancy ?? 0);
        $occupancyLimit = $this->getRoomCapacity($room);

        $room->availability_status =
            $currentOccupancy >= $occupancyLimit ? 'Full' : 'Available';

        $room->save();
    }
}