<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Permission\CheckPermissionsRequest;
use App\Http\Resources\AuthTokenResource;
use App\Http\Resources\UserResource;
use App\Services\AuthService;
use App\Services\PermissionService;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

#[Group('Auth', weight: 0)]
class AuthController extends Controller
{
    public function __construct(
        private readonly AuthService $authService,
        private readonly PermissionService $permissionService,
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
     * Change password
     *
     * Any logged-in user changes their own password, e.g. the temporary one from the
     * welcome email. Needs the current password (422 when wrong). Every other device
     * is logged out; the token used for this request keeps working.
     * Limited to 6 attempts per minute.
     */
    public function changePassword(ChangePasswordRequest $request): JsonResponse
    {
        $this->authService->changePassword($request->user(), $request->validated('password'));

        return response()->json([
            'success' => true,
            'message' => 'Password changed successfully.',
        ]);
    }

    /**
     * Current user
     *
     * Returns the login, role, permission keys and employee profile of the logged-in user.
     * Any logged-in user.
     */
    public function me(Request $request): UserResource
    {
        $user = $request->user()->loadMissing(['role', 'employee.department', 'employee.manager.user']);

        return (new UserResource($user))
            ->withMessage('Profile retrieved successfully.');
    }

    /**
     * My permissions
     *
     * The permission keys of the logged-in user, for the web app to decide which
     * pages, menus and buttons to show. Call it after login and cache it until
     * logout. Admin gets every key. Any logged-in user.
     *
     * @response array{success: true, message: string, data: array{role: string|null, has_all_permissions: bool, permissions: list<string>}}
     */
    public function permissions(Request $request): JsonResponse
    {
        $user = $request->user()->loadMissing('role.permissions');

        return response()->json([
            'success' => true,
            'message' => 'Permissions retrieved successfully.',
            'data' => [
                'role' => $user->role?->slug->value,
                'has_all_permissions' => (bool) $user->role?->isAdmin(),
                'permissions' => $user->permissionKeys(),
            ],
        ]);
    }

    /**
     * Check permissions
     *
     * Asks whether the logged-in user has each of the given permission keys, e.g.
     * before the web app opens a page. `allowed` is true only when every key is
     * granted; unknown keys count as not granted. Any logged-in user.
     *
     * @response array{success: true, message: string, data: array{allowed: bool, permissions: array<string, bool>}}
     */
    public function check(CheckPermissionsRequest $request): JsonResponse
    {
        $user = $request->user()->loadMissing('role.permissions');
        $result = $this->permissionService->check($user, $request->validated('permissions'));

        return response()->json([
            'success' => true,
            'message' => $result['allowed'] ? 'Access granted.' : 'Access denied.',
            'data' => $result,
        ]);
    }
}
