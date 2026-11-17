<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\CategoryRequest;
use App\Http\Requests\CategorySearchRequest;
use App\Http\Resources\CategoryResource;
use App\Services\CategoryService;

class CategoryController extends Controller
{
    public function __construct(private CategoryService $service) {}

    public function index(CategorySearchRequest $request)
    {
        $categories = $this->service->getAll($request->validated());

        return CategoryResource::collection($categories);
    }

    public function show(int $id)
    {
        $category = $this->service->getOne($id);

        return new CategoryResource($category);
    }

    public function store(CategoryRequest $request)
    {
        $category = $this->service->create($request->validated());

        return (new CategoryResource($category))->response()->setStatusCode(201);
    }

    public function update(int $id, CategoryRequest $request)
    {
        $category = $this->service->update($id, $request->validated());

        return new CategoryResource($category);
    }

    public function destroy(int $id)
    {
        $this->service->destroy($id);

        return response()->noContent();
    }
}
