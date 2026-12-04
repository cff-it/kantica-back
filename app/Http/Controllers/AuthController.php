<?php

namespace App\Http\Controllers;

use App\Actions\Auth\LoginAction;
use App\Actions\Auth\LogoutAction;
use App\Actions\Auth\RegisterUserAction;
use App\Actions\Auth\ShowCurrentUserAction;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Resources\CurrentUserResource;
use App\Http\Resources\UserResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthController extends Controller
{
    /**
     * @unauthenticated
     */
    public function register(RegisterRequest $request, RegisterUserAction $action): JsonResponse
    {
        $registered = $action($request->toDTO());

        return response()->json(
            [
                'token' => $registered->token,
                'user'  => UserResource::make($registered->user),
            ],
            201,
        );
    }

    /**
     * @unauthenticated
     */
    public function login(LoginRequest $request, LoginAction $action): JsonResponse
    {
        $token = $action($request->toDTO());

        return response()->json(['token' => $token]);
    }

    // Le compte connecté et ses droits (KAN-114)
    public function me(Request $request, ShowCurrentUserAction $action): CurrentUserResource
    {
        return CurrentUserResource::make($action($request->user()));
    }

    public function logout(Request $request, LogoutAction $action): JsonResponse
    {
        $action($request->user());

        return response()->json(null, 204);
    }
}
