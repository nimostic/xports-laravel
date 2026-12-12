<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use MongoDB\BSON\ObjectId;
use Stripe\StripeClient;

class PaymentController extends Controller
{
    private function stripe()
    {
        return new StripeClient(env('STRIPE_SECRET'));
    }

    private function submissions()
    {
        return DB::connection('mongodb')->getCollection('submissions');
    }

    private function contests()
    {
        return DB::connection('mongodb')->getCollection('contests');
    }

    // Create Stripe checkout session
    public function createCheckoutSession(Request $request)
    {
        $data = $request->validate([
            'price' => 'required|numeric|min:1',
            'contestName' => 'required|string',
            'contestId' => 'required|string',
            'participantName' => 'required|string',
            'participantPhoto' => 'nullable|string',
            'participantEmail' => 'required|email',
            'description' => 'nullable|string',
            'image' => 'nullable|url',
        ]);

        try {
            $amount = (int) round($data['price'] * 100);

            $productData = [
                'name' => 'Please pay for: ' . $data['contestName'],
            ];

            if (!empty($data['description'])) {
                $productData['description'] = $data['description'];
            }

            if (!empty($data['image'])) {
                $productData['images'] = [$data['image']];
            }

            $session = $this->stripe()->checkout->sessions->create([
                'line_items' => [
                    [
                        'price_data' => [
                            'currency' => 'usd',
                            'unit_amount' => $amount,
                            'product_data' => $productData,
                        ],
                        'quantity' => 1,
                    ],
                ],
                'mode' => 'payment',
                'metadata' => [
                    'contestId' => $data['contestId'],
                    'participantName' => $data['participantName'],
                    'participantPhoto' => $data['participantPhoto'] ?? '',
                ],
                'customer_email' => $data['participantEmail'],
                'success_url' => env('SITE_DOMAIN') . '/dashboard/payment-success?session_id={CHECKOUT_SESSION_ID}',
                'cancel_url' => env('SITE_DOMAIN') . '/dashboard/payment-cancelled/' . $data['contestId'],
            ]);

            return response()->json([
                'url' => $session->url,
            ]);

        } catch (\Throwable $error) {
            return response()->json([
                'message' => 'Unable to create checkout session',
                'error' => $error->getMessage(),
            ], 500);
        }
    }

    // Get checkout session details
    public function checkoutSession(string $sessionId)
    {
        try {
            $session = $this->stripe()->checkout->sessions->retrieve($sessionId);

            return response()->json([
                'transactionId' => $session->payment_intent,
                'contestId' => $session->metadata->contestId,
                'email' => $session->customer_email,
                'paymentStatus' => $session->payment_status,
                'amount' => $session->amount_total,
            ]);

        } catch (\Throwable $error) {
            return response()->json([
                'error' => $error->getMessage(),
            ], 400);
        }
    }

    // Save successful payment
    public function paymentSuccess(Request $request)
    {
        $data = $request->validate([
            'sessionId' => 'required|string',
        ]);

        try {
            $session = $this->stripe()->checkout->sessions->retrieve(
                $data['sessionId']
            );

            // Payment must actually be completed
            if ($session->payment_status !== 'paid') {
                return response()->json([
                    'success' => false,
                    'message' => 'Payment is not completed',
                ], 400);
            }

            $submissions = $this->submissions();

            // Prevent duplicate payment records
            $existingPayment = $submissions->findOne([
                'transactionId' => $session->payment_intent,
            ]);

            if ($existingPayment) {
                return response()->json([
                    'success' => true,
                    'message' => 'Already processed',
                ]);
            }

            $contestId = $session->metadata->contestId;

            if (!preg_match('/^[a-f\d]{24}$/i', $contestId)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Invalid contest ID',
                ], 400);
            }

            $contest = $this->contests()->findOne([
                '_id' => new ObjectId($contestId),
            ]);

            if (!$contest) {
                return response()->json([
                    'success' => false,
                    'message' => 'Contest not found',
                ], 404);
            }

            $submitInfo = [
                'contestName' => $contest['contestName'],
                'contestId' => $contestId,
                'contestType' => $contest['contestType'],
                'bannerImage' => $contest['bannerImage'] ?? '',
                'ownerEmail' => $contest['ownerEmail'],
                'participantEmail' => $session->customer_email,
                'participantName' => $session->metadata->participantName,
                'participantPhoto' => $session->metadata->participantPhoto,
                'paymentStatus' => $session->payment_status,
                'transactionId' => $session->payment_intent,
                'submissionStatus' => 'pending',
                'prizeMoney' => $contest['prizeMoney'],
                'price' => $session->amount_total / 100,
                'paidAt' => new \DateTimeImmutable(),
                'deadline' => $contest['deadline'],
            ];

            $submissions->insertOne($submitInfo);

            // Increase contest participant count
            $this->contests()->updateOne(
                ['_id' => new ObjectId($contestId)],
                ['$inc' => ['participantsCount' => 1]]
            );

            return response()->json([
                'success' => true,
            ]);

        } catch (\Throwable $error) {
            return response()->json([
                'success' => false,
                'message' => 'Payment processing failed',
                'error' => $error->getMessage(),
            ], 500);
        }
    }
}
