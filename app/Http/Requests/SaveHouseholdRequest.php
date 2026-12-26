<?php

namespace App\Http\Requests;

use App\Models\RevisionMaterial;

class SaveHouseholdRequest extends SaveArchiveRecordRequest
{
    protected function defaultMaterialId(): int
    {
        /** @var RevisionMaterial $material */
        $material = $this->route('material');

        return $material->id;
    }
}
