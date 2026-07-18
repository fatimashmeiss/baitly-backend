<?php

namespace App\Services;

use App\Models\Admin;
use App\Models\MaintenanceStaff;
use App\Models\Notification;
use App\Models\Resident;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;

class SystemNotificationService
{
    public function createResidentNotification(
        $residentId,
        $title,
        $message,
        $type = 'general',
        $isRead = false,
        $sendEmail = true
    ) {
        $resident = Resident::find($residentId);

        if (!$resident) {
            return null;
        }

        $notification = Notification::create([
            'resident_id' => $resident->resident_id,
            'title' => $title ?: 'Notification',
            'message' => $message ?: '',
            'notification_type' => $type ?: 'general',
            'is_read' => $isRead,
            'created_at' => now(),
        ]);

        if ($sendEmail && $resident->email) {
            $this->sendEmail(
                $resident->email,
                $this->getResidentName($resident),
                $title,
                $message
            );
        }

        return $notification;
    }

    public function notifyAdmins(
        $title,
        $message,
        $type = 'admin',
        $sendEmail = true
    ) {
        $admins = Admin::query()
            ->whereNotNull('email')
            ->get();

        foreach ($admins as $admin) {
            if ($sendEmail) {
                $this->sendEmail(
                    $admin->email,
                    $this->getAdminName($admin),
                    $title,
                    $message
                );
            }

            $this->createFlexibleNotification([
                'admin_id' => $admin->admin_id,
                'recipient_role' => 'admin',
                'recipient_email' => $admin->email,
                'title' => $title,
                'message' => $message,
                'notification_type' => $type,
                'is_read' => false,
            ]);
        }
    }

    public function notifyMaintenanceStaff(
        $staffId,
        $title,
        $message,
        $type = 'maintenance',
        $sendEmail = true
    ) {
        $staff = MaintenanceStaff::find($staffId);

        if (!$staff) {
            return null;
        }

        if ($sendEmail && $staff->email) {
            $this->sendEmail(
                $staff->email,
                $this->getMaintenanceStaffName($staff),
                $title,
                $message
            );
        }

        return $this->createFlexibleNotification([
            'staff_id' => $staff->staff_id,
            'recipient_role' => 'maintenance_staff',
            'recipient_email' => $staff->email,
            'title' => $title,
            'message' => $message,
            'notification_type' => $type,
            'is_read' => false,
        ]);
    }

    public function createFlexibleNotification(array $payload)
    {
        $data = [];

        $possibleFields = [
            'resident_id',
            'admin_id',
            'staff_id',
            'recipient_role',
            'recipient_email',
            'title',
            'message',
            'notification_type',
            'is_read',
            'created_at',
        ];

        foreach ($possibleFields as $field) {
            if (
                array_key_exists($field, $payload) &&
                Schema::hasColumn('notification', $field)
            ) {
                $data[$field] = $payload[$field];
            }
        }

        if (
            Schema::hasColumn('notification', 'title') &&
            !isset($data['title'])
        ) {
            $data['title'] = $payload['title'] ?? 'Notification';
        }

        if (
            Schema::hasColumn('notification', 'message') &&
            !isset($data['message'])
        ) {
            $data['message'] = $payload['message'] ?? '';
        }

        if (
            Schema::hasColumn('notification', 'notification_type') &&
            !isset($data['notification_type'])
        ) {
            $data['notification_type'] =
                $payload['notification_type'] ?? 'general';
        }

        if (
            Schema::hasColumn('notification', 'is_read') &&
            !isset($data['is_read'])
        ) {
            $data['is_read'] = false;
        }

        if (
            Schema::hasColumn('notification', 'created_at') &&
            !isset($data['created_at'])
        ) {
            $data['created_at'] = now();
        }

        try {
            return Notification::create($data);
        } catch (\Exception $e) {
            Log::warning(
                'Could not save flexible notification: ' .
                $e->getMessage()
            );

            return null;
        }
    }

    public function sendEmail($email, $name, $subject, $messageBody)
    {
        if (!$email) {
            return false;
        }

        try {
            Mail::raw(
                $messageBody ?: '',
                function ($message) use ($email, $name, $subject) {
                    if ($name) {
                        $message->to($email, $name);
                    } else {
                        $message->to($email);
                    }

                    $message->subject(
                        $subject ?: 'Baitly Notification'
                    );
                }
            );

            return true;
        } catch (\Exception $e) {
            Log::error(
                'Email sending failed: ' .
                $e->getMessage()
            );

            return false;
        }
    }

    private function getResidentName($resident)
    {
        $name = trim(
            ($resident->first_name ?? '') .
            ' ' .
            ($resident->last_name ?? '')
        );

        return $name ?: ($resident->email ?? 'Resident');
    }

    private function getAdminName($admin)
    {
        $name = trim(
            ($admin->first_name ?? '') .
            ' ' .
            ($admin->last_name ?? '')
        );

        return $name ?: ($admin->email ?? 'Admin');
    }

    private function getMaintenanceStaffName($staff)
    {
        $name = trim(
            ($staff->first_name ?? '') .
            ' ' .
            ($staff->last_name ?? '')
        );

        return $name ?: ($staff->email ?? 'Maintenance Staff');
    }
}