<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use MongoDB\BSON\ObjectId;


class ContestController extends Controller
{
    // Check user role using Firebase authenticated email
    private function hasRole(Request $request, string $role): bool
    {
        $email = $request->attributes->get('firebase_email');

        if (!$email) {
            return false;
        }

        $user = DB::connection('mongodb')
            ->getCollection('users')
            ->findOne([
                'email' => $email,
                'role' => $role,
            ]);

        return $user !== null;
    }

    // Create contest
    public function store(Request $request)
    {
        if (!$this->hasRole($request, 'creator')) {
            return response()->json([
                'message' => 'Forbidden access',
            ], 403);
        }

        try {
            $data = $request->all();

            $result = DB::connection('mongodb')
                ->getCollection('contests')
                ->insertOne($data);

            return response()->json([
                'acknowledged' => $result->isAcknowledged(),
                'insertedId' => (string) $result->getInsertedId(),
            ]);

        } catch (\Throwable $error) {
            return response()->json([
                'message' => 'Server error',
                'error' => $error->getMessage(),
            ], 500);
        }
    }

    // Get all contests with search, filter and pagination
    public function index(Request $request)
    {
        try {
            $searchText = $request->query('search');
            $skip = max(0, (int) $request->query('skip', 0));
            $limit = max(1, (int) $request->query('limit', 10));
            $type = $request->query('type');
            $status = $request->query('status');

            $query = [];

            if ($status) {
                $query['status'] = $status;
            }

            if ($searchText) {
                $safeSearch = preg_quote($searchText);

                $query['$or'] = [
                    [
                        'contestName' => [
                            '$regex' => $safeSearch,
                            '$options' => 'i',
                        ],
                    ],
                    [
                        'contestType' => [
                            '$regex' => $safeSearch,
                            '$options' => 'i',
                        ],
                    ],
                ];
            }

            if ($type && $type !== 'All') {
                $query['contestType'] = $type;
            }

            $collection = DB::connection('mongodb')
                ->getCollection('contests');

            $result = $collection->find($query, [
                'skip' => $skip,
                'limit' => $limit,
                'sort' => [
                    'participantsCount' => -1,
                ],
            ]);

            $total = $collection->countDocuments($query);

            return response()->json([
                'contests' => iterator_to_array($result, false),
                'total' => $total,
            ]);

        } catch (\Throwable $error) {
            return response()->json([
                'message' => 'Server error',
                'error' => $error->getMessage(),
            ], 500);
        }
    }

    // Get a single contest by ID
    public function show(string $id)
    {
        try {
            if (!preg_match('/^[a-f\d]{24}$/i', $id)) {
                return response()->json([
                    'message' => 'Invalid contest ID',
                ], 400);
            }

            $result = DB::connection('mongodb')
                ->getCollection('contests')
                ->find([
                    '_id' => new ObjectId($id),
                ]);

            return response()->json(
                iterator_to_array($result, false)
            );

        } catch (\Throwable $error) {
            return response()->json([
                'message' => 'Server error',
                'error' => $error->getMessage(),
            ], 500);
        }
    }

    // Get contests created by a specific user
    public function myContests(Request $request)
    {
        try {
            $email = $request->query('email');

            if (!$email) {
                return response()->json([
                    'message' => 'Email is required',
                ], 400);
            }

            $collection = DB::connection('mongodb')
                ->getCollection('contests');

            $result = $collection->find([
                'ownerEmail' => $email,
            ]);

            return response()->json(
                iterator_to_array($result, false)
            );

        } catch (\Throwable $error) {
            return response()->json([
                'message' => 'Server error',
                'error' => $error->getMessage(),
            ], 500);
        }
    }

    // Delete contest by owner
    public function destroy(Request $request, string $id)
    {
        try {
            if (!preg_match('/^[a-f\d]{24}$/i', $id)) {
                return response()->json([
                    'message' => 'Invalid contest ID',
                ], 400);
            }

            $email = $request->query('email');

            $result = DB::connection('mongodb')
                ->getCollection('contests')
                ->deleteOne([
                    '_id' => new ObjectId($id),
                    'ownerEmail' => $email,
                ]);

            return response()->json([
                'acknowledged' => $result->isAcknowledged(),
                'deletedCount' => $result->getDeletedCount(),
            ]);

        } catch (\Throwable $error) {
            return response()->json([
                'message' => 'Server error',
                'error' => $error->getMessage(),
            ], 500);
        }
    }

    // Update contest by owner
    public function update(Request $request, string $id)
    {
        if (!$this->hasRole($request, 'creator')) {
            return response()->json([
                'message' => 'Forbidden access',
            ], 403);
        }

        try {
            if (!preg_match('/^[a-f\d]{24}$/i', $id)) {
                return response()->json([
                    'message' => 'Invalid contest ID',
                ], 400);
            }

            $data = $request->validate([
                'contestName' => 'sometimes|string',
                'contestType' => 'sometimes|string',
                'price' => 'sometimes|numeric',
                'prizeMoney' => 'sometimes|numeric',
                'instruction' => 'sometimes|string',
                'description' => 'sometimes|string',
                'deadline' => 'sometimes',
            ]);

            $email = $request->query('email');

            $result = DB::connection('mongodb')
                ->getCollection('contests')
                ->updateOne(
                    [
                        '_id' => new ObjectId($id),
                        'ownerEmail' => $email,
                    ],
                    [
                        '$set' => $data,
                    ]
                );

            return response()->json([
                'acknowledged' => $result->isAcknowledged(),
                'matchedCount' => $result->getMatchedCount(),
                'modifiedCount' => $result->getModifiedCount(),
            ]);

        } catch (\Throwable $error) {
            return response()->json([
                'message' => 'Server error',
                'error' => $error->getMessage(),
            ], 500);
        }
    }

    // Admin approves or rejects a pending contest
    public function updateStatus(Request $request, string $contestId)
    {
        if (!$this->hasRole($request, 'admin')) {
            return response()->json([
                'message' => 'Forbidden access',
            ], 403);
        }

        try {
            if (!preg_match('/^[a-f\d]{24}$/i', $contestId)) {
                return response()->json([
                    'message' => 'Invalid contest ID',
                ], 400);
            }

            $status = $request->query('status');

            if (!$status) {
                return response()->json([
                    'message' => 'Status is required',
                ], 400);
            }

            $result = DB::connection('mongodb')
                ->getCollection('contests')
                ->updateOne(
                    [
                        '_id' => new ObjectId($contestId),
                    ],
                    [
                        '$set' => [
                            'status' => $status,
                        ],
                    ]
                );

            return response()->json([
                'acknowledged' => $result->isAcknowledged(),
                'matchedCount' => $result->getMatchedCount(),
                'modifiedCount' => $result->getModifiedCount(),
            ]);

        } catch (\Throwable $error) {
            return response()->json([
                'message' => 'Server error',
                'error' => $error->getMessage(),
            ], 500);
        }
    }

    // Admin deletes a contest
    public function adminDestroy(Request $request, string $id)
    {
        if (!$this->hasRole($request, 'admin')) {
            return response()->json([
                'message' => 'Forbidden access',
            ], 403);
        }

        try {
            if (!preg_match('/^[a-f\d]{24}$/i', $id)) {
                return response()->json([
                    'message' => 'Invalid contest ID',
                ], 400);
            }

            $result = DB::connection('mongodb')
                ->getCollection('contests')
                ->deleteOne([
                    '_id' => new ObjectId($id),
                ]);

            return response()->json([
                'acknowledged' => $result->isAcknowledged(),
                'deletedCount' => $result->getDeletedCount(),
            ]);

        } catch (\Throwable $error) {
            return response()->json([
                'message' => 'Server error',
                'error' => $error->getMessage(),
            ], 500);
        }
    }
}
