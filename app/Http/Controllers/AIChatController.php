<?php

namespace App\Http\Controllers;

use App\Models\Dorm;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class AIChatController extends Controller
{
    private string $pythonAiServiceUrl;

    private string $outOfScopeReply = 'Sorry, I can only help with Baitly dorm-related questions and website actions. You can ask me about finding a dorm, room prices, booking steps, payments, reviews, maintenance requests, notifications, or how to use Baitly.';

    private string $greetingReply = 'Hi! I’m Baitly Bot 🤖 I can help you find suitable dorms, compare room prices, understand booking steps, payments, reviews, maintenance requests, and other Baitly website actions.';

    public function __construct()
    {
        $baseUrl = rtrim(
            (string) config(
                'services.python_ai.url',
                'http://127.0.0.1:5000'
            ),
            '/'
        );

        $this->pythonAiServiceUrl = $baseUrl . '/chat';
    }

    public function chat(Request $request)
    {
        $request->validate([
            'message' => 'required|string|max:1000',
            'user_type' => 'nullable|string|max:50',
            'resident_id' => 'nullable',
        ]);

        $message = $request->input('message');

        if ($this->isGreetingOnly($message)) {
            return response()->json([
                'reply' => $this->greetingReply,
                'preferences' => [],
                'recommendations_count' => 0,
            ]);
        }

        if (!$this->isMessageInBaitlyScope($message)) {
            return response()->json([
                'reply' => $this->outOfScopeReply,
                'preferences' => [],
                'recommendations_count' => 0,
            ]);
        }

        try {
            $dorms = $this->getDormDataForAI();

            $response = Http::connectTimeout(15)
                ->timeout(90)
                ->post($this->pythonAiServiceUrl, [
                    'message' => $message,
                    'user_type' => $request->input('user_type'),
                    'resident_id' => $request->input('resident_id'),
                    'dorms' => $dorms,
                ]);

            if (!$response->successful()) {
                return response()->json([
                    'reply' => 'The Python AI service is not responding correctly right now.',
                    'message' => 'Python AI service error',
                ], 500);
            }

            return response()->json($response->json());
        } catch (\Exception $e) {
            return response()->json([
                'reply' => 'Sorry, I could not connect to the Python AI service. Please try again in a moment.',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    private function normalizeMessage(string $message): string
    {
        return strtolower(trim($message));
    }

    private function isGreetingOnly(string $message): bool
    {
        $cleanMessage = strtolower(trim($message));
        $cleanMessage = preg_replace(
            '/[^\p{L}\p{N}\s]/u',
            '',
            $cleanMessage
        );

        $greetings = [
            'hi',
            'hello',
            'hey',
            'salam',
            'مرحبا',
            'اهلا',
            'أهلا',
            'هلا',
            'hi bot',
            'hello bot',
            'hi baitly',
            'hello baitly',
            'what can you do',
            'how can you help',
            'help',
        ];

        return in_array($cleanMessage, $greetings, true);
    }

    private function isMessageInBaitlyScope(string $message): bool
    {
        $text = $this->normalizeMessage($message);

        $allowedKeywords = [
            'baitly',
            'dorm',
            'dorms',
            'housing',
            'house',
            'room',
            'rooms',
            'stay',
            'accommodation',
            'student',
            'students',
            'employee',
            'employees',
            'worker',
            'university',
            'campus',
            'city',
            'area',
            'location',
            'beirut',
            'hamra',
            'hadath',
            'fanar',
            'byblos',
            'jbeil',
            'tripoli',
            'saida',
            'sidon',
            'zahle',
            'zgharta',
            'ghobeiry',
            'ras maska',
            'budget',
            'price',
            'prices',
            'cost',
            'cheap',
            'affordable',
            'expensive',
            'single',
            'double',
            'triple',
            'shared',
            'studio',
            'apartment',
            'private',
            'available',
            'availability',
            'facilities',
            'facility',
            'wifi',
            'wi-fi',
            'laundry',
            'parking',
            'kitchen',
            'study',
            'booking',
            'book',
            'reserve',
            'reservation',
            'check-in',
            'check out',
            'check-out',
            'document',
            'documents',
            'upload',
            'payment',
            'payments',
            'pay',
            'stripe',
            'review',
            'reviews',
            'rating',
            'ratings',
            'maintenance',
            'request',
            'requests',
            'notification',
            'notifications',
            'login',
            'log in',
            'register',
            'registration',
            'account',
            'profile',
            'dashboard',
            'admin',
            'resident',
            'حجز',
            'سكن',
            'غرفة',
            'غرف',
            'طالب',
            'موظف',
            'جامعة',
            'دفع',
            'صيانة',
            'مراجعة',
            'تقييم',
            'اشعار',
            'إشعار',
            'تسجيل',
        ];

        foreach ($allowedKeywords as $keyword) {
            if (str_contains($text, $keyword)) {
                return true;
            }
        }

        $hasNumber = preg_match('/\b\d{2,5}\b/', $text);

        $hasHousingClue =
            str_contains($text, '$') ||
            str_contains($text, 'under') ||
            str_contains($text, 'below') ||
            str_contains($text, 'around') ||
            str_contains($text, 'near') ||
            str_contains($text, 'looking for');

        return (bool) ($hasNumber && $hasHousingClue);
    }

    private function getDormDataForAI(): array
    {
        $dorms = Dorm::with([
            'rooms.facilities',
            'images',
            'reviews',
        ])->get();

        return $dorms->map(function ($dorm) {
            $rooms = $dorm->rooms
                ->map(function ($room) {
                    return [
                        'room_id' => $room->room_id,
                        'dorm_id' => $room->dorm_id,
                        'room_number' => $room->room_number,
                        'room_type' => $room->room_type,
                        'room_capacity' => $room->room_capacity,
                        'current_occupancy' => $room->current_occupancy,
                        'occupancy_limit' => $room->occupancy_limit,
                        'room_price' => $room->room_price,
                        'availability_status' => $room->availability_status,
                        'facilities' => $room->facilities
                            ->map(function ($facility) {
                                return [
                                    'facility_id' => $facility->facility_id,
                                    'facility_name' => $facility->facility_name,
                                ];
                            })
                            ->values()
                            ->toArray(),
                    ];
                })
                ->values()
                ->toArray();

            $lowestPrice = collect($rooms)
                ->pluck('room_price')
                ->filter(function ($price) {
                    return (float) $price > 0;
                })
                ->min();

            return [
                'dorm_id' => $dorm->dorm_id,
                'dorm_name' => $dorm->dorm_name,
                'city' => $dorm->city,
                'area' => $dorm->area,
                'street' => $dorm->street,
                'building_number' => $dorm->building_number,
                'gps_location' => $dorm->gps_location,
                'dorm_description' => $dorm->dorm_description,
                'eligibility_requirements' => $dorm->eligibility_requirements,
                'contact_email' => $dorm->contact_email,
                'contact_phone' => $dorm->contact_phone,
                'rating' => $dorm->rating,
                'base_price' => $lowestPrice,
                'rooms' => $rooms,
                'images' => $dorm->images
                    ->map(function ($image) {
                        return [
                            'image_id' => $image->image_id,
                            'image_url' => $image->image_url,
                        ];
                    })
                    ->values()
                    ->toArray(),
                'reviews' => $dorm->reviews
                    ->map(function ($review) {
                        return [
                            'review_id' => $review->review_id,
                            'rating' => $review->rating,
                            'review_comment' => $review->review_comment,
                        ];
                    })
                    ->values()
                    ->toArray(),
            ];
        })->values()->toArray();
    }
}