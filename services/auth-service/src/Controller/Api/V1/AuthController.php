<?php

namespace App\Controller\Api\V1;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use App\DTO\RegisterRequest;
use App\DTO\LoginRequest;
use App\Service\AuthService;
use App\Service\TokenManager;
use Symfony\Component\HttpFoundation\Response;
use App\Presenter\UserPresenter;
use App\ArgumentResolver\BearerTokenResolver;
use Symfony\Component\HttpKernel\Attribute\ValueResolver;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Attribute\RateLimit;
use App\Service\SessionService;
use App\DTO\RefreshTokenRequest;

class AuthController extends AbstractController
{
    public function __construct(
        private readonly AuthService $service,
        private readonly TokenManager $tokens,
        private readonly UserPresenter $presenter,
        private readonly SessionService $session,
    ) {}

    #[Route('/api/v1/auth/register', name: 'auth_register', methods: 'POST')]
    public function register(
        #[MapRequestPayload]
        RegisterRequest $dto
    ): JsonResponse {
        $user = $this->service->register($dto);

        return new JsonResponse(
            ['user' => $this->presenter->present($user)],
            Response::HTTP_CREATED
        );
    }

    #[Route('/api/v1/auth/login', name: 'auth_login', methods: 'POST')]
    #[RateLimit('login_ip')]
    public function login(
        #[MapRequestPayload]
        LoginRequest $dto
    ): JsonResponse {
        $user = $this->service->login($dto);

        return new JsonResponse([
            'access_token' => $this->tokens->issue($user),
            'refresh_token' => $this->session->start($user),
            'token_type' => 'Bearer',
            'expires_in' => TokenManager::TTL,
            'user' => $this->presenter->present($user),
        ], headers: ['Cache-Control' => 'no-store', 'Pragma' => 'no-cache']);
    }

    #[Route('/api/v1/auth/me', name: 'auth_me', methods: 'GET')]
    public function me(
        #[ValueResolver(BearerTokenResolver::class)]
        string $token
    ): JsonResponse {
        $userId = $this->tokens->parse($token);
        $user = $this->service->userById($userId);

        return new JsonResponse(
            ['user' => $this->presenter->present($user)],
            headers: [
                'Cache-Control' => 'no-store',
                'Pragma' => 'no-cache',
                'Vary' => 'Authorization',
            ]
        );
    }

    #[Route('/api/v1/auth/refresh', name: 'auth_refresh', methods: 'POST')]
    public function refresh(
        #[MapRequestPayload]
        RefreshTokenRequest $dto
    ): JsonResponse {
        $session = $this->session->refresh($dto->refresh_token);

        return new JsonResponse([
            'access_token' => $this->tokens->issue($session->user),
            'refresh_token' => $session->token,
            'token_type' => 'Bearer',
            'expires_in' => TokenManager::TTL,
            'user' => $this->presenter->present($session->user),
        ], headers: ['Cache-Control' => 'no-store', 'Pragma' => 'no-cache']);
    }

    #[Route('/api/v1/auth/logout', name: 'auth_logout', methods: 'POST')]
    public function logout(
        #[MapRequestPayload]
        RefreshTokenRequest $dto
    ): Response {
        $this->session->logout($dto->refresh_token);

        return new Response(status: Response::HTTP_NO_CONTENT, headers: [
            'Cache-Control' => 'no-store',
            'Pragma' => 'no-cache'
        ]);
    }
}
