<?php

namespace App\Http\Controllers\Api\Isf\Cms;

use App\Http\Requests\Isf\QrisRequest;
use App\Models\Isf\Qris;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * CMS API — Upload Image QRIS (feature: qris, khusus CMS saja).
 */
class QrisController extends CmsResourceController
{
    protected string $model = Qris::class;

    protected array $listColumns = ['id', 'title', 'description', 'image_url', 'status', 'updated_at'];

    protected array $searchColumns = ['title', 'description'];

    protected array $order = ['id' => 'desc'];

    public function show(Qris $qris): JsonResponse
    {
        return $this->showModel($qris);
    }

    public function store(QrisRequest $request): JsonResponse
    {
        return $this->storeModel($request->validated());
    }

    public function update(QrisRequest $request, Qris $qris): JsonResponse
    {
        return $this->updateModel($qris, $request->validated());
    }

    public function destroy(Qris $qris): Response
    {
        return $this->destroyModel($qris);
    }
}
