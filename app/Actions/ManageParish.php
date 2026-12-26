<?php

namespace App\Actions;

use App\Models\Parish;
use App\Repositories\ParishRepository;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;

class ManageParish
{
    public function __construct(private ParishRepository $parishRepository) {}

    /** @param array<string, mixed> $data */
    public function create(array $data): Parish
    {
        return $this->parishRepository->create($data);
    }

    /** @param array<string, mixed> $data */
    public function update(int $parishId, array $data): void
    {
        $this->parishRepository->update($this->parishRepository->find($parishId), $data);
    }

    public function delete(int $parishId): void
    {
        if ($this->parishRepository->isInUse($this->parishRepository->find($parishId))) {
            throw ValidationException::withMessages(['general' => 'Парафія выкарыстоўваецца. Яе можна рэдагаваць, але нельга выдаліць.']);
        }
        try {
            $this->parishRepository->delete($parishId);
        } catch (QueryException $exception) {
            if ($exception->getCode() !== '23503') {
                throw $exception;
            }
            throw ValidationException::withMessages(['general' => 'Парафія ўжо выкарыстоўваецца. Выдаленне адхілена.']);
        }
    }
}
