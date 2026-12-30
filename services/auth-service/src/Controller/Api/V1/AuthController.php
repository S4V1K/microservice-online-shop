<?php

namespace App\Controller\Api\V1;

use App\ArgumentResolver\BearerTokenResolver;
use App\DTO\LoginRequest;
use App\DTO\RegisterRequest;
use App\Presenter\UserPresenter;
use App\Service\AuthService;
use App\Service\RefreshCookie;
use App\Service\SessionService;
use App\Service\TokenManager;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Attribute\RateLimit;
use Symfony\Component\HttpKernel\Attribute\ValueResolver;
use Symfony\Component\Routing\Attribute\Route;

class AuthController extends AbstractController
{
    public function __construct(
        private readonly AuthService $service,
        private readonly TokenManager $tokens,
        private readonly UserPresenter $presenter,
        private readonly SessionService $session,
        private readonly RefreshCookie $cookie,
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
        $refreshToken = $this->session->start($user);

        $response = new JsonResponse([
            'access_token' => $this->tokens->issue($user),
            'token_type' => 'Bearer',
            'expires_in' => TokenManager::TTL,
            'user' => $this->presenter->present($user),
        ], headers: ['Cache-Control' => 'no-store', 'Pragma' => 'no-cache']);
        $response->headers->setCookie($this->cookie->issue($refreshToken));

        return $response;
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
        Request $request
    ): JsonResponse {
        $session = $this->session->refresh($this->cookie->read($request));
        $response = new JsonResponse([
            'access_token' => $this->tokens->issue($session->user),
            'token_type' => 'Bearer',
            'expires_in' => TokenManager::TTL,
            'user' => $this->presenter->present($session->user),
        ], headers: ['Cache-Control' => 'no-store', 'Pragma' => 'no-cache']);
        $response->headers->setCookie($this->cookie->issue($session->token));

        return $response;
    }

    #[Route('/api/v1/auth/logout', name: 'auth_logout', methods: 'POST')]
    public function logout(
        Request $request
    ): Response {
        $this->session->logout($this->cookie->read($request));
        $response = new Response(status: Response::HTTP_NO_CONTENT, headers: [
            'Cache-Control' => 'no-store',
            'Pragma' => 'no-cache',
        ]);
        $response->headers->setCookie($this->cookie->clear());

        return $response;
    }
}
