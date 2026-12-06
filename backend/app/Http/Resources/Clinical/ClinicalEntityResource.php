<?php

namespace App\Http\Resources\Clinical;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ClinicalEntityResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $entity = $this->resource;

        return [
            'id' => $entity->getKey(),
            'tipo' => class_basename($entity),
            'atributos' => $entity->toArray(),
        ];
    }
}
