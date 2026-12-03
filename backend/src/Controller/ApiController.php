<?php

namespace App\Controller;

use App\Entity\User;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

abstract class ApiController extends AbstractController
{
    protected function currentUser(): User
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }

        return $user;
    }

    /**
     * @template T of object
     *
     * @param T|null $entity
     *
     * @return T
     */
    protected function found(?object $entity, string $what = 'Item'): object
    {
        if ($entity === null) {
            throw new NotFoundHttpException($what.' not found.');
        }

        return $entity;
    }
}
