<?php

namespace App\Http\Resources;

use App\Models\Contracts\JsonResourceful;
use Illuminate\Http\Resources\Json\JsonResource;

abstract class BaseJsonResource extends JsonResource
{
    // DO NOT REMOVE: This is declared is with a purpose for auto-completion of the fields
    private static $usedWithCollection;

    /** @var \Eloquent|JsonResourceful */
    public $resource;

    public static function usingWithCollection()
    {
        self::$usedWithCollection = true;
    }

    public static function notUsingWithCollection()
    {
        static::$usedWithCollection = null;
    }

    public function toArray($request): array
    {
        if (self::$usedWithCollection) {
            return $this->resource->asJsonResourceWithRelationships();
        }

        $response = [
            'data' => $this->resource->asJsonResourceWithRelationships(),
        ];

        if (is_null(self::$usedWithCollection)) {
            if (! empty($included = $this->resource->prepareIncluded())) {
                $response['included'] = $included;
            }
        }

        return $response;
    }

    /**
     * Restrict resource attributes to a minimal safe subset when the caller
     * holds only dropdown/reporting permissions rather than full entity access.
     */
    protected function projectAttributesPayload(array $payload, bool $allowFull, callable $restrictedAttributesResolver): array
    {
        if ($allowFull) {
            return $payload;
        }

        $restrictedAttributes = $restrictedAttributesResolver();

        if (array_key_exists('data', $payload) && is_array($payload['data']) && array_key_exists('attributes', $payload['data'])) {
            $payload['data']['attributes'] = $restrictedAttributes;
        } elseif (array_key_exists('attributes', $payload)) {
            $payload['attributes'] = $restrictedAttributes;
        }

        return $payload;
    }
}
