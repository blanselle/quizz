<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * These routes only declare the paths handled by the security firewalls
 * (json_login and refresh_jwt); the actions are never reached.
 */
final class AuthController extends AbstractController
{
    #[Route('/auth/login', name: 'auth_login', methods: ['POST'])]
    public function login(): Response
    {
        throw new \LogicException('Handled by the "login" firewall.');
    }

    #[Route('/auth/refresh', name: 'auth_refresh', methods: ['POST'])]
    public function refresh(): Response
    {
        throw new \LogicException('Handled by the "refresh" firewall.');
    }
}
