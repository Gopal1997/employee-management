<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Resources\AuthTokenResource;
use App\Http\Resources\UserResource;
use App\Services\AuthService;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

#[Group('Auth', weight: 0)]
class AuthController extends Controller
{
    public function __construct(
        private readonly AuthService $authService,
    ) {}

    /**
     * Log in
     *
     * Exchanges an email and password for an API token. Open to everyone.
     * Limited to 5 attempts per minute per email and IP (429 after that).
     * Returns 401 for a wrong email or password and 403 for an inactive account.
     *
     * @unauthenticated
     */
    #[Response(401, 'Invalid email or password', type: 'array{success: false, message: string}')]
    #[Response(403, 'Account is inactive', type: 'array{success: false, message: string}')]
    public function login(LoginRequest $request): AuthTokenResource
    {
        $result = $this->authService->login(
            $request->validated('email'),
            $request->validated('password'),
        );

        return (new AuthTokenResource($result))->withMessage('Logged in successfully.');
    }

    /**
     * Log out
     *
     * Revokes the token used for this request. Any logged-in user.
     */
    public function logout(Request $request): JsonResponse
    {
        $this->authService->logout($request->user());

        return response()->json([
            'success' => true,
            'message' => 'Logged out successfully.',
        ]);
    }

    /**
     * Current user
     *
     * Returns the profile and role of the logged-in user. Any logged-in user.
     */
    public function me(Request $request): UserResource
    {
        return (new UserResource($request->user()->loadMissing('role')))
            ->withMessage('Profile retrieved successfully.');
    }
}
