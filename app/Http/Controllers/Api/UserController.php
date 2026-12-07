<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class UserController extends Controller
{
    public function store(Request $request)
{
    $data = $request->validate([
        'email' => 'required|email',
        'displayName' => 'nullable|string',
        'photoURL' => 'nullable|url',
    ]);

    $collection = DB::connection('mongodb')
        ->getCollection('users');

    $existingUser = $collection->findOne([
        'email' => $data['email']
    ]);

    if ($existingUser) {
        return response()->json([
            'message' => 'User already exists'
        ], 409);
    }

    $data['role'] = 'user';
    $data['createdAt'] = now();
    $data['status'] = 'pending';

    $result = $collection->insertOne($data);

    return response()->json([
        'message' => 'User created successfully',
        'insertedId' => (string) $result->getInsertedId()
    ], 201);
}

   public function role(Request $request)
{
    $email = $request->attributes->get('firebase_email');

    $user = DB::connection('mongodb')
        ->getCollection('users')
        ->findOne(['email' => $email]);

    if (!$user) {
        return response()->json([
            'message' => 'User not found'
        ], 404);
    }

    return response()->json([
        'role' => $user['role'] ?? null,
        'status' => $user['status'] ?? null
    ]);
}
public function index(Request $request)
{
    $email = $request->attributes->get('firebase_email');

    $collection = DB::connection('mongodb')->getCollection('users');

    // Check admin permission
    $admin = $collection->findOne([
        'email' => $email,
        'role' => 'admin',
    ]);

    if (!$admin) {
        return response()->json([
            'message' => 'Forbidden access'
        ], 403);
    }

    // Search users
    $searchText = $request->query('searchText');

    $query = [];

    if ($searchText) {
        $safeSearch = preg_quote($searchText);

        $query['$or'] = [
            [
                'displayName' => [
                    '$regex' => $safeSearch,
                    '$options' => 'i'
                ]
            ],
            [
                'email' => [
                    '$regex' => $safeSearch,
                    '$options' => 'i'
                ]
            ],
        ];
    }

    $users = $collection->find($query, [
        'sort' => [
            'status' => -1,
            'createdAt' => -1
        ]
    ]);

    return response()->json(iterator_to_array($users));
}
 
public function updateRole(Request $request, string $id)
{
    $email = $request->attributes->get('firebase_email');

    $collection = DB::connection('mongodb')->getCollection('users');

    // Check admin
    $admin = $collection->findOne([
        'email' => $email,
        'role' => 'admin',
    ]);

    if (!$admin) {
        return response()->json([
            'message' => 'Forbidden access'
        ], 403);
    }

    // Validate role
    $data = $request->validate([
        'role' => 'required|in:user,creator,admin',
    ]);

    try {
        $objectId = new \MongoDB\BSON\ObjectId($id);

        $user = $collection->findOne([
            '_id' => $objectId
        ]);

        if (!$user) {
            return response()->json([
                'message' => 'User not found'
            ], 404);
        }

        $result = $collection->updateOne(
            ['_id' => $objectId],
            [
                '$set' => [
                    'role' => $data['role'],
                    'status' => 'approved',
                ]
            ]
        );

        return response()->json([
            'message' => 'User role updated successfully',
            'modifiedCount' => $result->getModifiedCount(),
        ]);

    } catch (\MongoDB\BSON\Exception\InvalidArgumentException $e) {
        return response()->json([
            'message' => 'Invalid user ID'
        ], 400);
    }
}
public function applyCreator(Request $request, string $email)
{
    // Firebase token theke logged-in user's email
    $loggedInEmail = $request->attributes->get('firebase_email');

    // User nijer account thekei apply korte parbe
    if (strtolower($loggedInEmail) !== strtolower($email)) {
        return response()->json([
            'message' => 'You can only apply for your own account'
        ], 403);
    }

    $collection = DB::connection('mongodb')->getCollection('users');

    $result = $collection->updateOne(
        ['email' => $loggedInEmail],
        ['$set' => ['status' => 'pending_creator']]
    );

    if ($result->getMatchedCount() === 0) {
        return response()->json([
            'message' => 'User not found'
        ], 404);
    }

    return response()->json([
        'message' => 'Creator application submitted successfully',
        'modifiedCount' => $result->getModifiedCount()
    ]);
}

public function topPerformers()
{
    $collection = DB::connection('mongodb')
        ->getCollection('contests');

    $result = $collection->aggregate([
        [
            '$match' => [
                'winnerEmail' => [
                    '$exists' => true,
                    '$ne' => ''
                ]
            ]
        ],
        [
            '$group' => [
                '_id' => '$winnerEmail',
                'name' => ['$first' => '$winnerName'],
                'photo' => ['$first' => '$winnerPhoto'],
                'totalWins' => ['$sum' => 1],
                'totalEarnings' => [
                    '$sum' => ['$toDouble' => '$prizeMoney']
                ]
            ]
        ],
        [
            '$sort' => [
                'totalWins' => -1,
                'totalEarnings' => -1
            ]
        ],
        [
            '$limit' => 3
        ]
    ]);

    return response()->json(iterator_to_array($result));
}

public function participate(Request $request)
{
    try {
        $email = $request->query('email');

        $query = [];

        if ($email) {
            $query = [
                'participantEmail' => $email
            ];
        }

        $collection = DB::connection('mongodb')
            ->getCollection('submissions');

        $result = $collection->find($query, [
            'sort' => ['deadline' => 1]
        ]);

        return response()->json(iterator_to_array($result));

    } catch (\Throwable $e) {
        return response()->json([
            'message' => 'Internal server error'
        ], 500);
    }
}

public function winners(Request $request)
{
    try {
        $email = $request->query('email');
        $limit = $request->query('limit');

        $query = [];

        if ($email) {
            $query['winnerEmail'] = $email;
        } else {
            $query['winnerEmail'] = [
                '$exists' => true,
                '$ne' => '',
            ];
        }

        $options = [
            'sort' => ['deadline' => -1],
        ];

        if ($limit !== null && is_numeric($limit)) {
            $options['limit'] = (int) $limit;
        }

        $collection = DB::connection('mongodb')
            ->getCollection('contests');

        $result = $collection->find($query, $options);

        return response()->json(
            iterator_to_array($result, false)
        );

    } catch (\Throwable $error) {
        return response()->json([
            'message' => 'Internal Server Error',
            'error' => $error->getMessage(),
        ], 500);
    }
}

public function declareWinner(Request $request, string $contestId)
{
    $data = $request->validate([
        'participantEmail' => 'required|email',
        'participantName' => 'required|string',
        '_id' => 'required|string',
        'participantPhoto' => 'nullable|string',
    ]);

    $loggedInEmail = $request->attributes->get('firebase_email');

    $contestCollection = DB::connection('mongodb')
        ->getCollection('contests');

    $submissionsCollection = DB::connection('mongodb')
        ->getCollection('submissions');

    $contest = $contestCollection->findOne([
        '_id' => new \MongoDB\BSON\ObjectId($contestId),
    ]);

    if (!$contest) {
        return response()->json([
            'message' => 'Contest not found',
        ], 404);
    }

    // Check contest owner
    if (strtolower($contest['ownerEmail']) !== strtolower($loggedInEmail)) {
        return response()->json([
            'message' => 'Forbidden: Only contest owner can declare winner',
        ], 403);
    }

    $contestCollection->updateOne(
        ['_id' => new \MongoDB\BSON\ObjectId($contestId)],
        ['$set' => [
            'winnerName' => $data['participantName'],
            'winnerEmail' => $data['participantEmail'],
            'winnerPhoto' => $data['participantPhoto'] ?? null,
            'status' => 'completed',
            'wonDate' => now(),
        ]]
    );

    $result = $submissionsCollection->updateOne(
        ['_id' => new \MongoDB\BSON\ObjectId($data['_id'])],
        ['$set' => ['isWinner' => true]]
    );

    return response()->json([
        'message' => 'Winner declared successfully',
        'modifiedCount' => $result->getModifiedCount(),
    ]);
}


public function showContest(string $id)
{
    try {
        if (!preg_match('/^[a-f\d]{24}$/i', $id)) {
            return response()->json([
                'message' => 'Invalid contest ID',
            ], 400);
        }

        $collection = DB::connection('mongodb')
            ->getCollection('contests');

        $result = $collection->find([
            '_id' => new \MongoDB\BSON\ObjectId($id),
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


public function myContests(Request $request)
{
    $email = $request->query('email');

    $collection = DB::connection('mongodb')
        ->getCollection('contests');

    $result = $collection->find([
        'ownerEmail' => $email,
    ]);

    return response()->json(
        iterator_to_array($result, false)
    );
}


public function deleteContest(Request $request, string $id)
{
    try {
        if (!preg_match('/^[a-f\d]{24}$/i', $id)) {
            return response()->json([
                'message' => 'Invalid contest ID',
            ], 400);
        }

        $email = $request->query('email');

        $collection = DB::connection('mongodb')
            ->getCollection('contests');

        $result = $collection->deleteOne([
            '_id' => new \MongoDB\BSON\ObjectId($id),
            'ownerEmail' => $email,
        ]);

        if ($result->getDeletedCount() === 0) {
            return response()->json([
                'message' => 'Contest not found or unauthorized',
            ], 404);
        }

        return response()->json([
            'message' => 'Contest deleted successfully',
        ]);

    } catch (\Throwable $error) {
        return response()->json([
            'message' => 'Server error',
            'error' => $error->getMessage(),
        ], 500);
    }
}

public function updateContest(Request $request, string $id)
{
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

        $collection = DB::connection('mongodb')
            ->getCollection('contests');

        $result = $collection->updateOne(
            [
                '_id' => new \MongoDB\BSON\ObjectId($id),
                'ownerEmail' => $email,
            ],
            [
                '$set' => $data,
            ]
        );

        if ($result->getMatchedCount() === 0) {
            return response()->json([
                'message' => 'Contest not found or unauthorized',
            ], 404);
        }

        return response()->json([
            'message' => 'Contest updated successfully',
            'modifiedCount' => $result->getModifiedCount(),
        ]);

    } catch (\Throwable $error) {
        return response()->json([
            'message' => 'Server error',
            'error' => $error->getMessage(),
        ], 500);
    }
}


}
