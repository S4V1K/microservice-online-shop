<?php

namespace App\Service;

use App\Entity\User;
use App\DTO\RegisterRequest;
use App\Repository\UserRepository;
use App\Exception\EmailAlreadyRegisteredException;
use App\DTO\LoginRequest;
use Doctrine\ORM\EntityManagerInterface;
use App\Exception\WrongCredentialsException;
use App\Exception\InvalidTokenException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;

class AuthService
{
    private const string DUMMY_HASH = '$2y$12$bwVEmbXDTBmhG688Z//rv.tNJDyG6dMFVKm8EWcL3mo8PmuVmEx/G';

    public function __construct(
        private readonly UserRepository $repository,
        private readonly EntityManagerInterface $entityManager,
    ) {}

    public function register(RegisterRequest $dto): User
    {
        if (null !== $this->repository->findOneBy(['email' => self::normalizeEmail($dto->email)])) {
            throw new EmailAlreadyRegisteredException();
        }

        $user = new User(
            name: trim($dto->name),
            email: self::normalizeEmail($dto->email),
            password: password_hash($dto->password, PASSWORD_DEFAULT),
        );

        try {
            $this->entityManager->persist($user);
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException) {
            throw new EmailAlreadyRegisteredException();
        }

        return $user;
    }

    public function login(LoginRequest $dto): User
    {
        $user = $this->repository->findOneBy(['email' => self::normalizeEmail($dto->email)]);
        if (null === $user) {
            password_verify($dto->password, self::DUMMY_HASH);
            throw new WrongCredentialsException();
        }

        if (!password_verify($dto->password, $user->getPassword())) {
            throw new WrongCredentialsException();
        }

        return $user;
    }

    public function userById(int $userId): User
    {
        $user = $this->repository->find($userId);
        if (null === $user) {
            throw new InvalidTokenException();
        }

        return $user;
    }

    private static function normalizeEmail(string $email): string
    {
        return trim(mb_strtolower($email));
    }
}
