<?php

namespace App\Http\Resources\Diagnostics;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DiagnosticFileResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->getKey(),
            'mime_type' => $this->mime_type,
            'tamano_bytes' => $this->tamano_bytes,
            'subido_en' => $this->created_at,
            'descarga' => route('diagnostics.files.download', [
                'hospital' => $this->hospital_id,
                'file' => $this->getKey(),
            ]),
        ];
    }
}
