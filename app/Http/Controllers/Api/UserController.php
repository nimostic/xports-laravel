<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use MongoDB\BSON\ObjectId;

class UserController extends Controller
{
    // 1. POST /users
    // Register a new user
    public function store(Request $request)
    {
        $data = $request->validate([
            'email' => 'required|email',
            'displayName' => 'nullable|string',
            'photoURL' => 'nullable|string',
        ]);

        $collection = DB::connection('mongodb')->getCollection('users');

        $existingUser = $collection->findOne([
            'email' => $data['email'],
        ]);

        if ($existingUser) {
            return response()->json([
                'message' => 'user exists',
            ]);
        }

        $data['role'] = 'user';
        $data['createdAt'] = now();

        $result = $collection->insertOne($data);

        return response()->json([
            'acknowledged' => $result->isAcknowledged(),
            'insertedId' => (string) $result->getInsertedId(),
        ]);
    }

    // 2. GET /users
    // Get all users (Admin only)
    public function index(Request $request)
    {
        $email = $request->attributes->get('firebase_email');

        $collection = DB::connection('mongodb')->getCollection('users');

        // Verify admin
        $admin = $collection->findOne([
            'email' => $email,
            'role' => 'admin',
        ]);

        if (!$admin) {
            return response()->json([
                'message' => 'forbidden access',
            ], 403);
        }

        $searchText = $request->query('searchText');

        $query = [];

        if ($searchText) {
            $query['$or'] = [
                [
                    'displayName' => [
                        '$regex' => $searchText,
                        '$options' => 'i',
                    ],
                ],
                [
                    'email' => [
                        '$regex' => $searchText,
                        '$options' => 'i',
                    ],
                ],
            ];
        }

        $users = $collection->find($query, [
            'sort' => [
                'status' => -1,
                'createdAt' => -1,
            ],
        ]);

        return response()->json(
            iterator_to_array($users, false)
        );
    }

    // 3. DELETE /users/{id}
    // Delete a user
    public function destroy(string $id)
    {
        try {
            if (!preg_match('/^[a-f\d]{24}$/i', $id)) {
                return response()->json([
                    'message' => 'Invalid user ID',
                ], 400);
            }

            $collection = DB::connection('mongodb')->getCollection('users');

            $result = $collection->deleteOne([
                '_id' => new ObjectId($id),
            ]);

            if ($result->getDeletedCount() === 0) {
                return response()->json([
                    'message' => 'user not found',
                ]);
            }

            return response()->json([
                'acknowledged' => $result->isAcknowledged(),
                'deletedCount' => $result->getDeletedCount(),
            ]);

        } catch (\Throwable $error) {
            return response()->json([
                'message' => 'Server error occurred',
            ], 500);
        }
    }

    // 4. PATCH /users/role/{id}
    // Update user role (Admin only)
    public function updateRole(Request $request, string $id)
    {
        $email = $request->attributes->get('firebase_email');

        $collection = DB::connection('mongodb')->getCollection('users');

        // Verify admin
        $admin = $collection->findOne([
            'email' => $email,
            'role' => 'admin',
        ]);

        if (!$admin) {
            return response()->json([
                'message' => 'forbidden access',
            ], 403);
        }

        $data = $request->validate([
            'role' => 'required|in:user,creator,admin',
        ]);

        try {
            if (!preg_match('/^[a-f\d]{24}$/i', $id)) {
                return response()->json([
                    'message' => 'Invalid user ID',
                ], 400);
            }

            $objectId = new ObjectId($id);

            $user = $collection->findOne([
                '_id' => $objectId,
            ]);

            if (!$user) {
                return response()->json([
                    'message' => 'user not found',
                ]);
            }

            $result = $collection->updateOne(
                ['_id' => $objectId],
                [
                    '$set' => [
                        'role' => $data['role'],
                        'status' => 'approved',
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
                'message' => 'Server error occurred',
            ], 500);
        }
    }

    // 5. GET /users/role
    // Get logged-in user's role
    public function role(Request $request)
    {
        $email = $request->attributes->get('firebase_email');

        $collection = DB::connection('mongodb')->getCollection('users');

        $user = $collection->findOne([
            'email' => $email,
        ]);

        return response()->json([
            'role' => $user['role'] ?? null,
            'status' => $user['status'] ?? null,
        ]);
    }

    // 6. PATCH /users/apply-creator/{email}
    // Apply for creator role
    public function applyCreator(Request $request, string $email)
    {
        $loggedInEmail = $request->attributes->get('firebase_email');

        // User can apply only for their own account
        if (strtolower($loggedInEmail ?? '') !== strtolower($email)) {
            return response()->json([
                'message' => 'You can only apply for your own account',
            ], 403);
        }

        $collection = DB::connection('mongodb')->getCollection('users');

        $result = $collection->updateOne(
            ['email' => $email],
            [
                '$set' => [
                    'status' => 'pending_creator',
                ],
            ]
        );

        if ($result->getMatchedCount() === 0) {
            return response()->json([
                'message' => 'User not found',
            ], 404);
        }

        return response()->json([
            'acknowledged' => $result->isAcknowledged(),
            'matchedCount' => $result->getMatchedCount(),
            'modifiedCount' => $result->getModifiedCount(),
        ]);
    }

    // 7. GET /admin-stats
    // Admin dashboard statistics
    public function adminStats(Request $request)
    {
        $email = $request->attributes->get('firebase_email');

        $userCollection = DB::connection('mongodb')->getCollection('users');
        $contestCollection = DB::connection('mongodb')->getCollection('contests');
        $submissionsCollection = DB::connection('mongodb')->getCollection('submissions');

        // Verify admin
        $admin = $userCollection->findOne([
            'email' => $email,
            'role' => 'admin',
        ]);

        if (!$admin) {
            return response()->json([
                'message' => 'forbidden access',
            ], 403);
        }

        // User statistics
        $totalUsers = $userCollection->countDocuments();

        $totalCreators = $userCollection->countDocuments([
            'role' => 'creator',
        ]);

        $generalUsers = $userCollection->countDocuments([
            'role' => 'user',
        ]);

        // Contest statistics
        $totalContests = $contestCollection->countDocuments();

        $activeContests = $contestCollection->countDocuments([
            'status' => 'accepted',
        ]);

        // Total revenue
        $revenueResult = $submissionsCollection->aggregate([
            [
                '$group' => [
                    '_id' => null,
                    'totalPrice' => [
                        '$sum' => '$price',
                    ],
                ],
            ],
        ]);

        $revenueData = iterator_to_array($revenueResult, false);

        $revenue = $revenueData[0]['totalPrice'] ?? 0;

        // User growth by month
        $growthResult = $userCollection->aggregate([
            [
                '$group' => [
                    '_id' => [
                        '$dateToString' => [
                            'format' => '%Y-%m',
                            'date' => '$createdAt',
                        ],
                    ],
                    'count' => [
                        '$sum' => 1,
                    ],
                ],
            ],
            [
                '$sort' => [
                    '_id' => 1,
                ],
            ],
            [
                '$limit' => 6,
            ],
        ]);

        $userGrowth = iterator_to_array($growthResult, false);

        $monthNames = [
            1 => 'Jan',
            2 => 'Feb',
            3 => 'Mar',
            4 => 'Apr',
            5 => 'May',
            6 => 'Jun',
            7 => 'Jul',
            8 => 'Aug',
            9 => 'Sep',
            10 => 'Oct',
            11 => 'Nov',
            12 => 'Dec',
        ];

        $formattedGrowth = [];

        foreach ($userGrowth as $item) {
            $parts = explode('-', $item['_id']);

            $monthNumber = (int) $parts[1];

            $formattedGrowth[] = [
                'month' => $monthNames[$monthNumber],
                'users' => $item['count'],
            ];
        }

        return response()->json([
            'totalUsers' => $totalUsers,
            'generalUsers' => $generalUsers,
            'totalCreators' => $totalCreators,
            'totalContests' => $totalContests,
            'activeContests' => $activeContests,
            'revenue' => $revenue,
            'growth' => $formattedGrowth,
        ]);
    }
}
