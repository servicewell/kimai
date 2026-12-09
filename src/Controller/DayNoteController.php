<?php

/*
 * This file is part of the Kimai time-tracking app.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace App\Controller;

use App\Entity\DayNote;
use App\Entity\User;
use App\Repository\DayNoteRepository;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route(path: '/day-notes/{id}', requirements: ['id' => '\d+'])]
#[IsGranted('IS_AUTHENTICATED_REMEMBERED')]
final class DayNoteController extends AbstractController
{
    /** Return the notes for one visible calendar or report period. */
    #[Route(name: 'day_notes', methods: ['GET'])]
    public function list(User $user, Request $request, DayNoteRepository $notes): JsonResponse
    {
        $this->denyAccessUnlessGranted('day_note_view', $user);
        $from = $this->date($request->query->getString('from'));
        $until = $this->date($request->query->getString('until'));
        if ($until < $from || $until > $from->modify('+62 days')) {
            throw new BadRequestHttpException('Invalid period');
        }

        $response = new JsonResponse((object) $notes->forPeriod($user, $from, $until));
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    /** Save a note for the selected employee and local date. */
    #[Route(name: 'day_note_save', methods: ['POST'])]
    public function save(User $user, Request $request, DayNoteRepository $notes): Response
    {
        $this->denyAccessUnlessGranted('day_note_edit', $user);
        if (!$this->isCsrfTokenValid('day_note_' . $user->getId(), $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token');
        }

        $date = $this->date($request->request->getString('date'));
        if (!$request->request->has('text') || !$request->request->has('revision')) {
            throw new BadRequestHttpException('Missing note fields');
        }

        $text = trim($request->request->getString('text'));
        if (mb_strlen($text) > DayNote::MAX_LENGTH) {
            throw new BadRequestHttpException('Note is too long');
        }

        $saved = $notes->save($user, $date, $text, $request->request->getString('revision'));

        return new Response(null, $saved ? Response::HTTP_NO_CONTENT : Response::HTTP_CONFLICT);
    }

    private function date(string $value): \DateTimeImmutable
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if ($date === false || $date->format('Y-m-d') !== $value || $value < '1000-01-01') {
            throw new BadRequestHttpException('Invalid date');
        }

        return $date;
    }
}
