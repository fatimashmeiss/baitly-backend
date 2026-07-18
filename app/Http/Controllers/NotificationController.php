<?php

namespace App\Http\Controllers;

use App\Models\Admin;
use App\Models\MaintenanceStaff;
use App\Models\Notification;
use App\Models\Resident;
use App\Services\SystemNotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;

class NotificationController extends Controller
{
    private SystemNotificationService $notificationService;

    public function __construct(SystemNotificationService $notificationService)
    {
        $this->notificationService = $notificationService;
    }

    public function index()
    {
        return response()->json(
            Notification::with([
                'resident',
            ])->orderByDesc('notification_id')->get()
        );
    }

    public function show($id)
    {
        $notification = Notification::with([
            'resident',
        ])->find($id);

        if (!$notification) {
            return response()->json([
                'message' => 'Notification not found',
            ], 404);
        }

        return response()->json($notification);
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'resident_id' => 'nullable|integer|exists:resident,resident_id',
            'admin_id' => 'nullable|integer|exists:admin,admin_id',
            'staff_id' => 'nullable|integer|exists:maintenancestaff,staff_id',
            'recipient_email' => 'nullable|email|max:255',
            'recipient_role' => 'nullable|string|max:50',
            'title' => 'nullable|string|max:100',
            'message' => 'nullable|string',
            'notification_type' => 'nullable|string|max:50',
            'is_read' => 'nullable|boolean',
            'send_email' => 'nullable|boolean',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Notification validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $title = $request->title ?? 'Notification';
        $message = $request->message ?? '';
        $type = $request->notification_type ?? 'general';
        $isRead = $request->is_read ?? false;
        $sendEmail = $request->has('send_email') ? $request->boolean('send_email') : true;

        if ($request->resident_id) {
            $notification = $this->notificationService->createResidentNotification(
                $request->resident_id,
                $title,
                $message,
                $type,
                $isRead,
                $sendEmail
            );

            return response()->json([
                'message' => 'Notification added successfully',
                'data' => $notification ? $notification->load(['resident']) : null,
            ], 201);
        }

        if ($request->admin_id) {
            $admin = Admin::find($request->admin_id);

            if (!$admin) {
                return response()->json([
                    'message' => 'Admin not found',
                ], 404);
            }

            if ($sendEmail && $admin->email) {
                $this->notificationService->sendEmail(
                    $admin->email,
                    trim(($admin->first_name ?? '') . ' ' . ($admin->last_name ?? '')),
                    $title,
                    $message
                );
            }

            $notification = $this->notificationService->createFlexibleNotification([
                'admin_id' => $admin->admin_id,
                'recipient_email' => $admin->email,
                'recipient_role' => 'admin',
                'title' => $title,
                'message' => $message,
                'notification_type' => $type,
                'is_read' => $isRead,
                'created_at' => now(),
            ]);

            return response()->json([
                'message' => 'Admin notification added successfully',
                'data' => $notification,
            ], 201);
        }

        if ($request->staff_id) {
            $staff = MaintenanceStaff::find($request->staff_id);

            if (!$staff) {
                return response()->json([
                    'message' => 'Maintenance staff not found',
                ], 404);
            }

            $notification = $this->notificationService->notifyMaintenanceStaff(
                $staff->staff_id,
                $title,
                $message,
                $type,
                $sendEmail
            );

            return response()->json([
                'message' => 'Maintenance staff notification added successfully',
                'data' => $notification,
            ], 201);
        }

        if ($request->recipient_email) {
            if ($sendEmail) {
                $this->notificationService->sendEmail(
                    $request->recipient_email,
                    null,
                    $title,
                    $message
                );
            }

            $notification = $this->notificationService->createFlexibleNotification([
                'recipient_email' => $request->recipient_email,
                'recipient_role' => $request->recipient_role ?? 'general',
                'title' => $title,
                'message' => $message,
                'notification_type' => $type,
                'is_read' => $isRead,
                'created_at' => now(),
            ]);

            return response()->json([
                'message' => 'Email notification sent successfully',
                'data' => $notification,
            ], 201);
        }

        if ($request->recipient_role === 'admin') {
            $this->notificationService->notifyAdmins(
                $title,
                $message,
                $type,
                $sendEmail
            );

            return response()->json([
                'message' => 'Admin notifications sent successfully',
            ], 201);
        }

        return response()->json([
            'message' => 'Please provide resident_id, admin_id, staff_id, recipient_email, or recipient_role.',
        ], 422);
    }

    public function update(Request $request, $id)
    {
        $notification = Notification::find($id);

        if (!$notification) {
            return response()->json([
                'message' => 'Notification not found',
            ], 404);
        }

        $validator = Validator::make($request->all(), [
            'resident_id' => 'sometimes|required|integer|exists:resident,resident_id',
            'title' => 'nullable|string|max:100',
            'message' => 'nullable|string',
            'notification_type' => 'nullable|string|max:50',
            'is_read' => 'nullable|boolean',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Notification update validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        if ($request->has('resident_id')) {
            $notification->resident_id = $request->resident_id;
        }

        if ($request->has('title')) {
            $notification->title = $request->title;
        }

        if ($request->has('message')) {
            $notification->message = $request->message;
        }

        if ($request->has('notification_type')) {
            $notification->notification_type = $request->notification_type;
        }

        if ($request->has('is_read')) {
            $notification->is_read = $request->is_read;
        }

        if (Schema::hasColumn('notification', 'updated_at')) {
            $notification->updated_at = now();
        }

        $notification->save();

        return response()->json([
            'message' => 'Notification updated successfully',
            'data' => $notification->load([
                'resident',
            ]),
        ]);
    }

    public function destroy($id)
    {
        $notification = Notification::find($id);

        if (!$notification) {
            return response()->json([
                'message' => 'Notification not found',
            ], 404);
        }

        $notification->delete();

        return response()->json([
            'message' => 'Notification deleted successfully',
        ]);
    }
}