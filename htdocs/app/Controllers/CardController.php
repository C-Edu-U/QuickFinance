<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Repositories\CardRepository;
use App\Services\CardInput;

/** Card JSON actions. The cards list lives on the accounts page. */
final class CardController
{
    private CardRepository $cards;
    private int $userId;

    public function __construct()
    {
        $this->cards = new CardRepository();
        $this->userId = (int) Auth::id();
    }

    public function store(Request $request): Response
    {
        [$data, $errors] = CardInput::validate($request->post, $this->userId);
        if ($errors !== []) {
            return Response::json(['errors' => $errors], 422);
        }
        $this->cards->create($this->userId, $data);
        return AccountController::done(t('cards.saved', ['name' => $data['name']]));
    }

    public function update(Request $request, string $id): Response
    {
        $card = $this->find($id);
        if ($card === null) {
            return Router::error(404, $request);
        }
        [$data, $errors] = CardInput::validate($request->post, $this->userId, (int) $card['id']);
        if ($errors !== []) {
            return Response::json(['errors' => $errors], 422);
        }
        $this->cards->update($this->userId, (int) $card['id'], $data);
        return AccountController::done(t('cards.saved', ['name' => $data['name']]));
    }

    public function archive(Request $request, string $id): Response
    {
        $card = $this->find($id);
        if ($card === null) {
            return Router::error(404, $request);
        }
        $this->cards->archive($this->userId, (int) $card['id']);
        return AccountController::done(t('cards.archived', ['name' => $card['name']]));
    }

    public function restore(Request $request, string $id): Response
    {
        $card = $this->find($id);
        if ($card === null) {
            return Router::error(404, $request);
        }
        $this->cards->restore($this->userId, (int) $card['id']);
        return AccountController::done(t('cards.restored', ['name' => $card['name']]));
    }

    public function destroy(Request $request, string $id): Response
    {
        $card = $this->find($id);
        if ($card === null) {
            return Router::error(404, $request);
        }
        if ($this->cards->isInUse($this->userId, (int) $card['id'])) {
            return Response::json(['error' => t('cards.errors.in_use')], 409);
        }
        $this->cards->delete($this->userId, (int) $card['id']);
        return AccountController::done(t('cards.deleted', ['name' => $card['name']]));
    }

    /** @return array<string, mixed>|null */
    private function find(string $id): ?array
    {
        return ctype_digit($id) ? $this->cards->find($this->userId, (int) $id) : null;
    }
}
