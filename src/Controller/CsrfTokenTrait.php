<?php

namespace App\Controller;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

trait CsrfTokenTrait
{
    private function validToken(Request $request, string $id): bool
    {
        if ($this->isCsrfTokenValid($id, $request->request->get('_csrf_token'))) {
            return true;
        }

        $this->addFlash('danger', $this->expiredPageMessage());

        return false;
    }

    private function validHeaderToken(Request $request, string $id): bool
    {
        return $this->isCsrfTokenValid($id, $request->headers->get('X-CSRF-Token'));
    }

    private function expiredPageResponse(): JsonResponse
    {
        return $this->json(['error' => $this->expiredPageMessage()], Response::HTTP_FORBIDDEN);
    }

    private function expiredPageMessage(): string
    {
        return 'La page a expiré : rechargez-la et réessayez.';
    }
}
