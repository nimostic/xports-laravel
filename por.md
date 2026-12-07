আমরা Xports project-এর Node.js/Express backend Laravel-এ migrate করছি। Frontend React + Vite আগের মতোই থাকবে। Backend Laravel 12, database MongoDB Atlas (`xports`) এবং authentication Firebase Authentication দিয়ে করা হয়েছে।

**Already completed:**

- Laravel + MongoDB Atlas connection
- Firebase authentication এবং VerifyFirebaseToken middleware
- User registration, user list, role, role update এবং creator application APIs
- Contest single details, my contests এবং delete contest APIs
- Winners, top performers এবং participate APIs
- Submission-related APIs (সব submissions এবং user's submissions)
- Declare winner API

**Your remaining tasks:**

1. Update Contest API test/fix
2. Create Contest API
3. Contest list search, filter, pagination
4. Admin statistics
5. Admin contest approval এবং delete
6. Contest submissions এবং registration check APIs
7. Task submission API verify
8. Stripe payment APIs

**Important:**

- MongoDB database already connected.
- Firebase service account configured locally.
- Never push `.env`, Firebase service account JSON, Stripe secret or MongoDB credentials.
- Frontend axios baseURL: `http://127.0.0.1:8000/api`
- Laravel API routes are in `routes/api.php`.
- Controller: `app/Http/Controllers/Api/UserController.php`
- Firebase middleware: `app/Http/Middleware/VerifyFirebaseToken.php`

Please continue from the existing code. Avoid recreating already completed APIs.
