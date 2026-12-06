<?php

namespace App\Repositories;

use App\Models\Brand;
use Exception;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * Class BrandRepository
 */
class BrandRepository extends BaseRepository
{
    /**
     * @var array
     */
    protected $fieldSearchable = [
        'name',
        'description',
        'created_at',
    ];

    /**
     * @var string[]
     */
    protected $allowedFields = [
        'name',
        'description',
    ];

    /**
     * Return searchable fields
     */
    public function getFieldsSearchable(): array
    {
        return $this->fieldSearchable;
    }

    /**
     * Configure the Model
     **/
    public function model(): string
    {
        return Brand::class;
    }

    public function storeBrand($input)
    {
        try {
            DB::beginTransaction();
            $brand = $this->create($input);
            if (isset($input['image']) && $input['image']) {
                $media = app(\App\Services\Media\ImageProcessingService::class)->attachToMediaCollection(
                    $brand,
                    $input['image'],
                    Brand::PATH,
                    config('app.media_disc')
                );
            }
            DB::commit();

            return $brand;
        } catch (Exception $e) {
            DB::rollBack();
            throw new UnprocessableEntityHttpException($e->getMessage());
        }
    }

    public function updateBrand($input, $id)
    {
        try {
            DB::beginTransaction();
            $brand = $this->update($input, $id);
            if (isset($input['image']) && $input['image']) {
                $brand['image_url'] = app(\App\Services\Media\ImageProcessingService::class)->attachToMediaCollection(
                    $brand,
                    $input['image'],
                    Brand::PATH,
                    config('app.media_disc'),
                    null,
                    true
                );
            }
            DB::commit();

            return $brand;
        } catch (Exception $e) {
            DB::rollBack();
            throw new UnprocessableEntityHttpException($e->getMessage());
        }
    }
}
