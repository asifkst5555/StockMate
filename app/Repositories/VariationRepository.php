<?php

namespace App\Repositories;

use App\Models\Variation;
use Exception;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * Class UserRepository
 */
class VariationRepository extends BaseRepository
{
    /**
     * @var array
     */
    protected $fieldSearchable = [
        'name',
        'created_at',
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
    public function model()
    {
        return Variation::class;
    }


    public function store($input)
    {
        try {
            DB::beginTransaction();
            $variation = $this->create([
                'name' => $input['name'],
            ]);
            foreach ($input['variation_types'] ?? [] as $type) {
                $variation->variation_types()->create([
                    'name' => $type['name'],
                ]);
            }
            DB::commit();
        } catch (Exception $e) {
            DB::rollBack();
            throw new UnprocessableEntityHttpException($e->getMessage());
        }

        return $variation->load('variation_types');
    }

    public function update($input, $id)
    {
        try {
            DB::beginTransaction();

            $variation = Variation::findOrFail($id);
            $variation->update([
                'name' => $input['name'],
            ]);

            foreach ($input['deleted_variation_types'] ?? [] as $type) {
                if (isset($type['id'])) {
                    // Enforce strict parent ownership so cross-parent/cross-tenant IDs fail before delete.
                    $variationType = $variation->variation_types()
                        ->withCount('variationProducts')
                        ->findOrFail((int) $type['id']);
                    if ($variationType->variation_products_count) {
                        throw new UnprocessableEntityHttpException('Variation Type "' . $variationType->name .
                            '" is already in use');
                    }
                    $variationType->delete();
                }
            }

            foreach ($input['variation_types'] ?? [] as $type) {
                if (! empty($type['id'])) {
                    // Enforce strict parent ownership so cross-parent/cross-tenant IDs fail before update.
                    $variationType = $variation->variation_types()->findOrFail((int) $type['id']);
                    $variationType->update([
                        'name' => $type['name'],
                    ]);
                } else {
                    $variation->variation_types()->create([
                        'name' => $type['name'],
                    ]);
                }
            }

            DB::commit();
        } catch (ModelNotFoundException $e) {
            DB::rollBack();
            throw $e;
        } catch (Exception $e) {
            DB::rollBack();
            throw new UnprocessableEntityHttpException($e->getMessage());
        }

        return $variation->fresh('variation_types');
    }
}
