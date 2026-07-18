<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Payment;
use App\Services\SystemNotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Stripe\StripeClient;

class PaymentController extends Controller
{
    private SystemNotificationService $notificationService;

    public function __construct(SystemNotificationService $notificationService)
    {
        $this->notificationService = $notificationService;
    }

    public function index()
    {
        return response()->json(
            Payment::with([
                'booking.resident',
                'booking.room.dorm',
            ])->get()
        );
    }

    public function show($id)
    {
        $payment = Payment::with([
            'booking.resident',
            'booking.room.dorm',
        ])->find($id);

        if (!$payment) {
            return response()->json([
                'message' => 'Payment not found',
            ], 404);
        }

        return response()->json($payment);
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'booking_id' => 'required|integer|exists:booking,booking_id',
            'amount' => 'required|numeric|min:0',
            'payment_method' => 'required|string|max:100',
            'payment_status' => 'nullable|string|in:pending,paid,refunded',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Payment validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $existingPaidPayment = Payment::where('booking_id', $request->booking_id)
            ->where('payment_status', 'paid')
            ->first();

        if ($existingPaidPayment) {
            return response()->json([
                'message' => 'This booking has already been paid.',
                'data' => $existingPaidPayment->load([
                    'booking.resident',
                    'booking.room.dorm',
                ]),
            ], 422);
        }

        $data = [
            'booking_id' => $request->booking_id,
            'amount' => $request->amount,
            'payment_method' => $request->payment_method,
            'payment_status' => $request->payment_status ?? 'paid',
        ];

        if (Schema::hasColumn('payment', 'created_at')) {
            $data['created_at'] = now();
        }

        $payment = Payment::create($data);

        $payment->load([
            'booking.resident',
            'booking.room.dorm',
        ]);

        if ($payment->payment_status === 'paid') {
            $this->notifyPaymentCompleted($payment->booking, $payment);
        }

        return response()->json([
            'message' => 'Payment added successfully',
            'data' => $payment,
        ], 201);
    }

    public function createStripeCheckoutSession(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'booking_id' => 'required|integer|exists:booking,booking_id',
            'amount' => 'nullable|numeric|min:0',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Stripe checkout validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $stripeSecret = env('STRIPE_SECRET');

        if (!$stripeSecret || str_contains($stripeSecret, 'your_secret_key_here')) {
            return response()->json([
                'message' => 'Stripe secret key is not configured in the backend .env file.',
            ], 500);
        }

        $booking = Booking::with([
            'resident',
            'room.dorm',
        ])->find($request->booking_id);

        if (!$booking) {
            return response()->json([
                'message' => 'Booking not found.',
            ], 404);
        }

        $bookingStatus = strtolower($booking->booking_status ?? '');

        if ($bookingStatus !== 'approved') {
            return response()->json([
                'message' => 'Only approved bookings can be paid.',
            ], 422);
        }

        $existingPaidPayment = Payment::where('booking_id', $booking->booking_id)
            ->where('payment_status', 'paid')
            ->first();

        if ($existingPaidPayment) {
            return response()->json([
                'message' => 'This booking has already been paid.',
                'data' => $existingPaidPayment,
            ], 422);
        }

        $amount = Number_format(
            (float) ($request->amount ?? $booking->total_price ?? $booking->room?->room_price ?? 0),
            2,
            '.',
            ''
        );

        $amount = (float) $amount;

        if ($amount <= 0) {
            return response()->json([
                'message' => 'Payment amount must be greater than zero.',
            ], 422);
        }

        $amountInCents = (int) round($amount * 100);

        $frontendUrl = rtrim(env('FRONTEND_URL', 'http://localhost:3000'), '/');

        $dormName = $booking->room?->dorm?->dorm_name ?? 'Baitly Dorm';
        $roomNumber = $booking->room?->room_number ?? '-';
        $roomType = $booking->room?->room_type ?? '-';

        $productName = 'Booking Payment - ' . $dormName;
        $description = 'Room ' . $roomNumber . ' - ' . $roomType;

        $sessionPayload = [
            'mode' => 'payment',
            'payment_method_types' => ['card'],
            'client_reference_id' => (string) $booking->booking_id,
            'line_items' => [
                [
                    'price_data' => [
                        'currency' => 'usd',
                        'product_data' => [
                            'name' => $productName,
                            'description' => $description,
                        ],
                        'unit_amount' => $amountInCents,
                    ],
                    'quantity' => 1,
                ],
            ],
            'metadata' => [
                'booking_id' => (string) $booking->booking_id,
                'resident_id' => (string) $booking->resident_id,
                'dorm_name' => (string) $dormName,
            ],
            'success_url' => $frontendUrl . '/payment-success?session_id={CHECKOUT_SESSION_ID}&bookingId=' . $booking->booking_id,
            'cancel_url' => $frontendUrl . '/payment-cancel?bookingId=' . $booking->booking_id,
        ];

        if ($booking->resident && $booking->resident->email) {
            $sessionPayload['customer_email'] = $booking->resident->email;
        }

        try {
            $stripe = new StripeClient($stripeSecret);

            $session = $stripe->checkout->sessions->create($sessionPayload);

            return response()->json([
                'message' => 'Stripe checkout session created successfully.',
                'checkout_url' => $session->url,
                'session_id' => $session->id,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Stripe checkout session could not be created.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function confirmStripePayment(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'session_id' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Stripe confirmation validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $stripeSecret = env('STRIPE_SECRET');

        if (!$stripeSecret || str_contains($stripeSecret, 'your_secret_key_here')) {
            return response()->json([
                'message' => 'Stripe secret key is not configured in the backend .env file.',
            ], 500);
        }

        try {
            $stripe = new StripeClient($stripeSecret);

            $session = $stripe->checkout->sessions->retrieve($request->session_id);

            if (($session->payment_status ?? '') !== 'paid') {
                return response()->json([
                    'message' => 'Payment is not completed yet.',
                    'stripe_payment_status' => $session->payment_status ?? null,
                ], 422);
            }

            $bookingId = $session->metadata->booking_id ?? $session->client_reference_id ?? null;

            if (!$bookingId) {
                return response()->json([
                    'message' => 'Booking ID was not found in the Stripe session.',
                ], 422);
            }

            $booking = Booking::with([
                'resident',
                'room.dorm',
            ])->find($bookingId);

            if (!$booking) {
                return response()->json([
                    'message' => 'Booking not found.',
                ], 404);
            }

            $existingPaidPayment = Payment::where('booking_id', $booking->booking_id)
                ->where('payment_status', 'paid')
                ->first();

            if ($existingPaidPayment) {
                return response()->json([
                    'message' => 'Payment was already confirmed.',
                    'data' => $existingPaidPayment->load([
                        'booking.resident',
                        'booking.room.dorm',
                    ]),
                ]);
            }

            $amount = (float) (($session->amount_total ?? 0) / 100);

            if ($amount <= 0) {
                $amount = (float) ($booking->total_price ?? $booking->room?->room_price ?? 0);
            }

            $data = [
                'booking_id' => $booking->booking_id,
                'amount' => $amount,
                'payment_method' => 'Stripe Checkout',
                'payment_status' => 'paid',
            ];

            if (Schema::hasColumn('payment', 'created_at')) {
                $data['created_at'] = now();
            }

            $payment = Payment::create($data);

            $payment->load([
                'booking.resident',
                'booking.room.dorm',
            ]);

            $this->notifyPaymentCompleted($booking, $payment);

            return response()->json([
                'message' => 'Stripe payment confirmed successfully.',
                'data' => $payment,
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Stripe payment confirmation failed.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function update(Request $request, $id)
    {
        $payment = Payment::find($id);

        if (!$payment) {
            return response()->json([
                'message' => 'Payment not found',
            ], 404);
        }

        $validator = Validator::make($request->all(), [
            'booking_id' => 'sometimes|required|integer|exists:booking,booking_id',
            'amount' => 'sometimes|required|numeric|min:0',
            'payment_method' => 'sometimes|required|string|max:100',
            'payment_status' => 'sometimes|required|string|in:pending,paid,refunded',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Payment update validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $oldStatus = $payment->payment_status;

        if ($request->has('booking_id')) {
            $payment->booking_id = $request->booking_id;
        }

        if ($request->has('amount')) {
            $payment->amount = $request->amount;
        }

        if ($request->has('payment_method')) {
            $payment->payment_method = $request->payment_method;
        }

        if ($request->has('payment_status')) {
            $payment->payment_status = $request->payment_status;
        }

        $payment->save();

        $payment->load([
            'booking.resident',
            'booking.room.dorm',
        ]);

        if ($oldStatus !== 'paid' && $payment->payment_status === 'paid') {
            $this->notifyPaymentCompleted($payment->booking, $payment);
        }

        return response()->json([
            'message' => 'Payment updated successfully',
            'data' => $payment,
        ]);
    }

    public function destroy($id)
    {
        $payment = Payment::find($id);

        if (!$payment) {
            return response()->json([
                'message' => 'Payment not found',
            ], 404);
        }

        $payment->delete();

        return response()->json([
            'message' => 'Payment deleted successfully',
        ]);
    }

    private function notifyPaymentCompleted($booking, $payment)
    {
        if (!$booking || !$payment) {
            return;
        }

        $resident = $booking->resident;
        $dormName = $booking->room?->dorm?->dorm_name ?? 'your dorm';
        $amount = number_format((float) $payment->amount, 2);

        if ($resident) {
            $this->notificationService->createResidentNotification(
                $resident->resident_id,
                'Payment Completed Successfully',
                'Your payment of $' . $amount . ' for ' . $dormName . ' has been completed successfully.',
                'payment',
                false,
                true
            );
        }

        $this->notificationService->notifyAdmins(
            'New Payment Completed',
            'A resident completed a payment of $' . $amount . ' for ' . $dormName . '.',
            'payment',
            true
        );
    }
}