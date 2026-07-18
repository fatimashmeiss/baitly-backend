<?php

namespace App\Http\Controllers;

use App\Models\MaintenanceRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class MaintenanceRequestController extends Controller
{
    public function index()
    {
        $maintenanceRequests = MaintenanceRequest::with($this->requestRelations())
            ->orderByDesc('request_date')
            ->orderByDesc('request_id')
            ->get()
            ->map(function ($maintenanceRequest) {
                return $this->formatMaintenanceRequest($maintenanceRequest);
            })
            ->values();

        return response()->json($maintenanceRequests);
    }

    public function show($id)
    {
        $maintenanceRequest = MaintenanceRequest::with([
            'booking.resident',
            'booking.room.dorm',
            'staff',
            'maintenanceStaff',
        ])->find($id);

        if (!$maintenanceRequest) {
            return response()->json([
                'message' => 'Maintenance request not found',
            ], 404);
        }

        return response()->json($this->formatMaintenanceRequest($maintenanceRequest));
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'booking_id' => 'required|integer|exists:booking,booking_id',
            'staff_id' => 'nullable|integer',
            'maintenance_id' => 'nullable|integer',
            'request_title' => 'nullable|string|max:100',
            'maintenance_category' => 'nullable|string|max:100',
            'priority' => 'nullable|string|in:Low,Medium,High,Urgent,low,medium,high,urgent',
            'issue_description' => 'nullable|string',
            'request_description' => 'nullable|string',
            'request_status' => 'nullable|string|in:pending,in_progress,resolved,completed',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Maintenance request validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $issueDescription = $request->issue_description ?? $request->request_description;

        if (!$issueDescription) {
            return response()->json([
                'message' => 'Maintenance request validation failed',
                'errors' => [
                    'issue_description' => ['The issue description field is required.'],
                ],
            ], 422);
        }

        $requestStatus = $this->normalizeStatus($request->request_status ?? 'pending');

        $maintenanceRequest = MaintenanceRequest::create([
            'booking_id' => $request->booking_id,
            'staff_id' => $this->getSubmittedStaffId($request),
            'request_title' => $request->request_title ?? 'Maintenance Request',
            'maintenance_category' => $request->maintenance_category ?? 'General',
            'priority' => $this->normalizePriority($request->priority ?? 'Medium'),
            'issue_description' => $issueDescription,
            'request_status' => $requestStatus,
            'request_date' => now(),
        ]);

        return response()->json([
            'message' => 'Maintenance request added successfully',
            'data' => $this->formatMaintenanceRequest($maintenanceRequest),
        ], 201);
    }

    public function update(Request $request, $id)
    {
        $maintenanceRequest = MaintenanceRequest::find($id);

        if (!$maintenanceRequest) {
            return response()->json([
                'message' => 'Maintenance request not found',
            ], 404);
        }

        $validator = Validator::make($request->all(), [
            'booking_id' => 'sometimes|required|integer|exists:booking,booking_id',
            'staff_id' => 'nullable|integer',
            'maintenance_id' => 'nullable|integer',
            'request_title' => 'nullable|string|max:100',
            'maintenance_category' => 'nullable|string|max:100',
            'priority' => 'nullable|string|in:Low,Medium,High,Urgent,low,medium,high,urgent',
            'issue_description' => 'nullable|string',
            'request_description' => 'nullable|string',
            'request_status' => 'nullable|string|in:pending,in_progress,resolved,completed',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Maintenance request update validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        if ($request->has('booking_id')) {
            $maintenanceRequest->booking_id = $request->booking_id;
        }

        if ($request->has('staff_id') || $request->has('maintenance_id')) {
            $maintenanceRequest->staff_id = $this->getSubmittedStaffId($request);
        }

        if ($request->has('request_title')) {
            $maintenanceRequest->request_title = $request->request_title;
        }

        if ($request->has('maintenance_category')) {
            $maintenanceRequest->maintenance_category = $request->maintenance_category;
        }

        if ($request->has('priority')) {
            $maintenanceRequest->priority = $this->normalizePriority($request->priority);
        }

        if ($request->has('issue_description')) {
            $maintenanceRequest->issue_description = $request->issue_description;
        }

        if ($request->has('request_description')) {
            $maintenanceRequest->issue_description = $request->request_description;
        }

        if ($request->has('request_status')) {
            $maintenanceRequest->request_status = $this->normalizeStatus($request->request_status);
        }

        $maintenanceRequest->save();

        return response()->json([
            'message' => 'Maintenance request updated successfully',
            'data' => $this->formatMaintenanceRequest($maintenanceRequest),
        ]);
    }

    public function claim(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'staff_id' => 'nullable|integer',
            'maintenance_id' => 'nullable|integer',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Maintenance claim validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $staffId = $this->getSubmittedStaffId($request);

        if (!$staffId) {
            return response()->json([
                'message' => 'Maintenance staff account was not found. Please login again.',
            ], 422);
        }

        $maintenanceRequest = MaintenanceRequest::find($id);

        if (!$maintenanceRequest) {
            return response()->json([
                'message' => 'Maintenance request not found',
            ], 404);
        }

        $currentStaffId = $maintenanceRequest->staff_id;
        $currentStatus = $this->normalizeStatus($maintenanceRequest->request_status);

        if ($currentStatus === 'resolved') {
            return response()->json([
                'message' => 'This maintenance request is already resolved.',
            ], 422);
        }

        if ($currentStaffId && (int) $currentStaffId !== (int) $staffId) {
            return response()->json([
                'message' => 'This request has already been taken by another maintenance staff member.',
            ], 409);
        }

        $maintenanceRequest->staff_id = $staffId;
        $maintenanceRequest->request_status = 'in_progress';
        $maintenanceRequest->save();

        return response()->json([
            'message' => 'Maintenance request taken successfully',
            'data' => $this->formatMaintenanceRequest($maintenanceRequest),
        ]);
    }

    public function completeAssigned(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'staff_id' => 'nullable|integer',
            'maintenance_id' => 'nullable|integer',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Maintenance completion validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $staffId = $this->getSubmittedStaffId($request);

        if (!$staffId) {
            return response()->json([
                'message' => 'Maintenance staff account was not found. Please login again.',
            ], 422);
        }

        $maintenanceRequest = MaintenanceRequest::find($id);

        if (!$maintenanceRequest) {
            return response()->json([
                'message' => 'Maintenance request not found',
            ], 404);
        }

        if (!$maintenanceRequest->staff_id) {
            return response()->json([
                'message' => 'This request has not been taken yet.',
            ], 422);
        }

        if ((int) $maintenanceRequest->staff_id !== (int) $staffId) {
            return response()->json([
                'message' => 'Only the maintenance staff member who took this request can mark it as resolved.',
            ], 403);
        }

        $maintenanceRequest->request_status = 'resolved';
        $maintenanceRequest->save();

        return response()->json([
            'message' => 'Maintenance request resolved successfully',
            'data' => $this->formatMaintenanceRequest($maintenanceRequest),
        ]);
    }

    public function destroy($id)
    {
        $maintenanceRequest = MaintenanceRequest::find($id);

        if (!$maintenanceRequest) {
            return response()->json([
                'message' => 'Maintenance request not found',
            ], 404);
        }

        $maintenanceRequest->delete();

        return response()->json([
            'message' => 'Maintenance request deleted successfully',
        ]);
    }


    private function requestRelations()
    {
        return [
            'booking.resident',
            'booking.room.dorm',
            'staff',
            'maintenanceStaff',
        ];
    }

    private function formatMaintenanceRequest(MaintenanceRequest $maintenanceRequest)
    {
        $maintenanceRequest->loadMissing($this->requestRelations());

        $booking = $maintenanceRequest->booking;
        $resident = $booking ? $booking->resident : null;
        $room = $booking ? $booking->room : null;
        $dorm = $room ? $room->dorm : null;
        $staff = $maintenanceRequest->staff ?: $maintenanceRequest->maintenanceStaff;

        $residentName = $this->getPersonName($resident, 'Resident');
        $staffName = $this->getPersonName($staff, '');

        $data = $maintenanceRequest->toArray();

        $data['maintenance_request_id'] = $maintenanceRequest->request_id;
        $data['request_id'] = $maintenanceRequest->request_id;

        $data['resident_id'] = $resident ? $resident->resident_id : ($booking ? $booking->resident_id : null);
        $data['resident_name'] = $residentName;
        $data['email'] = $resident ? $resident->email : null;

        $data['dorm_id'] = $dorm ? $dorm->dorm_id : ($room ? $room->dorm_id : null);
        $data['dorm_name'] = $dorm ? $dorm->dorm_name : null;

        $data['room_id'] = $room ? $room->room_id : ($booking ? $booking->room_id : null);
        $data['room_number'] = $room ? $room->room_number : null;
        $data['room_type'] = $room ? $room->room_type : null;

        $data['staff_id'] = $maintenanceRequest->staff_id;
        $data['maintenance_id'] = $maintenanceRequest->staff_id;
        $data['assigned_staff_name'] = $staffName;

        return $data;
    }

    private function getPersonName($person, $fallback)
    {
        if (!$person) {
            return $fallback;
        }

        $firstName = $person->first_name ?? '';
        $lastName = $person->last_name ?? '';

        $fullName =
            $person->full_name ??
            $person->name ??
            trim($firstName . ' ' . $lastName);

        if ($fullName) {
            return $fullName;
        }

        if ($fallback === 'Resident' && isset($person->resident_id)) {
            return 'Resident #' . $person->resident_id;
        }

        if (!$fallback && isset($person->staff_id)) {
            return 'Maintenance Staff #' . $person->staff_id;
        }

        return $fallback;
    }

    private function normalizeStatus($status)
    {
        $value = strtolower(trim((string) $status));

        if ($value === 'completed') {
            return 'resolved';
        }

        if ($value === 'in progress') {
            return 'in_progress';
        }

        if ($value === 'in_progress') {
            return 'in_progress';
        }

        if ($value === 'resolved') {
            return 'resolved';
        }

        return 'pending';
    }

    private function normalizePriority($priority)
    {
        $value = strtolower(trim((string) $priority));

        if ($value === 'low') {
            return 'Low';
        }

        if ($value === 'high') {
            return 'High';
        }

        if ($value === 'urgent') {
            return 'Urgent';
        }

        return 'Medium';
    }

    private function getSubmittedStaffId(Request $request)
    {
        if ($request->filled('staff_id')) {
            return $request->staff_id;
        }

        if ($request->filled('maintenance_id')) {
            return $request->maintenance_id;
        }

        return null;
    }
}