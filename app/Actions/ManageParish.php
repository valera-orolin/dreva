<?php

namespace App\Actions;

use App\Models\Parish;
use App\Repositories\ParishRepository;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;

class ManageParish
{
    public function __construct(private ParishRepository $parishes) {}

    /** @param array<string, mixed> $data */
    public function create(array $data): Parish
    {
        return $this->parishes->create($data);
    }

    /** @param array<string, mixed> $data */
    public function update(int $parishId, array $data): void
    {
        $this->parishes->update($this->parishes->find($parishId), $data);
    }

    public function delete(int $parishId): void
    {
        if ($this->parishes->isInUse($this->parishes->find($parishId))) {
            throw ValidationException::withMessages(['general' => 'Парафія выкарыстоўваецца. Яе можна рэдагаваць, але нельга выдаліць.']);
        }
        try {
            $this->parishes->delete($parishId);
        } catch (QueryException $exception) {
            if ($exception->getCode() !== '23503') {
                throw $exception;
            }
            throw ValidationException::withMessages(['general' => 'Парафія ўжо выкарыстоўваецца. Выдаленне адхілена.']);
        }
    }
}
