<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\User;
use App\Service\RobotUserProvider;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

class BannedUserChecker implements UserCheckerInterface
{
    public function __construct(
        private RobotUserProvider $robotUserProvider,
    ) {}

    public function checkPreAuth(UserInterface $user): void
    {
        if (!$user instanceof User) {
            return;
        }

        if ($user->isBanned()) {
            throw new CustomUserMessageAuthenticationException(
                'Votre compte a été suspendu. Veuillez contacter un administrateur.',
            );
        }

        if ($this->robotUserProvider->isRobotUser($user)) {
            throw new CustomUserMessageAuthenticationException('Connexion impossible avec un compte système.');
        }
    }

    public function checkPostAuth(UserInterface $user, #[\SensitiveParameter] ?TokenInterface $token = null): void
    {
        if (!$user instanceof User) {
            return;
        }

        if ($user->isBanned()) {
            throw new CustomUserMessageAccountStatusException(
                'Votre compte a été suspendu. Veuillez contacter un administrateur.',
            );
        }
    }
}
