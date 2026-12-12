<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use MongoDB\BSON\ObjectId;

class SubmissionController extends Controller
{
    private function submissions()
    {
        return DB::connection('mongodb')->getCollection('submissions');
    }

    // Submit contest task
    public function storeTask(Request $request)
    {
        $data = $request->validate([
            'participantEmail' => 'required|email',
            'contestId' => 'required|string',
            'submissionLink' => 'required|string',
            'submittedAt' => 'required',
        ]);

        $submissions = $this->submissions();

        $submission = $submissions->findOne([
            'participantEmail' => $data['participantEmail'],
            'contestId' => $data['contestId'],
        ]);

        if (!$submission) {
            return response()->json([
                'message' => 'Registration not found for this contest',
            ], 404);
        }

        if (($submission['submissionStatus'] ?? '') === 'submitted') {
            return response()->json([
                'message' => 'You have already submitted for this contest',
                'registered' => true,
            ], 400);
        }

        $result = $submissions->updateOne(
            ['_id' => $submission['_id']],
            [
                '$set' => [
                    'submissionLink' => $data['submissionLink'],
                    'submissionStatus' => 'submitted',
                    'submittedAt' => $data['submittedAt'],
                ],
            ]
        );

        return response()->json([
            'acknowledged' => $result->isAcknowledged(),
            'modifiedCount' => $result->getModifiedCount(),
        ]);
    }

    // Check paid registration
    public function checkRegistration(Request $request)
    {
        $email = $request->query('email');
        $contestId = $request->query('contestId');

        if (!$email || !$contestId) {
            return response()->json([
                'message' => 'Missing params',
            ], 400);
        }

        $submission = $this->submissions()->findOne([
            'participantEmail' => $email,
            'contestId' => $contestId,
            'paymentStatus' => 'paid',
        ]);

        if ($submission) {
            return response()->json([
                'registered' => true,
                'status' => $submission['submissionStatus'] ?? null,
            ]);
        }

        return response()->json([
            'registered' => false,
        ]);
    }

    // Get all submissions of a contest
    public function contestSubmissions(string $contestId)
    {
        $result = $this->submissions()->find([
            'contestId' => $contestId,
        ])->toArray();

        return response()->json($result);
    }
}
