<?php

namespace App\Services\Catalog;

use App\Models\Category;
use App\Models\Company;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CategoryService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(Company $company, array $data): Category
    {
        return DB::transaction(function () use ($company, $data): Category {
            $parentId = $this->validateParent($company, $data['parent_id'] ?? null);

            return Category::query()->create([
                'company_id' => $company->id,
                'parent_id' => $parentId,
                'code' => strtoupper(trim((string) $data['code'])),
                'name' => trim((string) $data['name']),
                'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Category $category, array $data): Category
    {
        return DB::transaction(function () use ($category, $data): Category {
            $parentId = array_key_exists('parent_id', $data)
                ? $this->validateParent($category->company, $data['parent_id'], $category)
                : $category->parent_id;

            $category->fill([
                'parent_id' => $parentId,
                'code' => strtoupper(trim((string) $data['code'])),
                'name' => trim((string) $data['name']),
            ]);

            if (array_key_exists('is_active', $data)) {
                $category->is_active = (bool) $data['is_active'];
            }

            $category->save();

            return $category->refresh();
        });
    }

    public function delete(Category $category): void
    {
        if ($category->children()->exists()) {
            throw ValidationException::withMessages([
                'category' => 'Kategori tidak dapat dihapus karena masih memiliki sub-kategori.',
            ]);
        }

        if ($category->products()->exists()) {
            throw ValidationException::withMessages([
                'category' => 'Kategori tidak dapat dihapus karena masih digunakan oleh produk.',
            ]);
        }

        $category->delete();
    }

    private function validateParent(Company $company, mixed $parentId, ?Category $current = null): ?int
    {
        if ($parentId === null || $parentId === '') {
            return null;
        }

        $parent = Category::query()
            ->where('company_id', $company->id)
            ->find((int) $parentId);

        if (! $parent) {
            throw ValidationException::withMessages([
                'parent_id' => 'Kategori induk tidak ditemukan pada perusahaan ini.',
            ]);
        }

        if ($current !== null) {
            if ((int) $parent->id === (int) $current->id) {
                throw ValidationException::withMessages([
                    'parent_id' => 'Kategori tidak boleh menjadi induk bagi dirinya sendiri.',
                ]);
            }

            // Walk ancestors to prevent circular hierarchy
            $cursor = $parent;
            $visited = [(int) $current->id];
            while ($cursor !== null && $cursor->parent_id !== null) {
                if (in_array((int) $cursor->parent_id, $visited, true)) {
                    throw ValidationException::withMessages([
                        'parent_id' => 'Hierarki kategori tidak boleh melingkar (circular).',
                    ]);
                }
                $visited[] = (int) $cursor->id;
                $cursor = Category::query()->find($cursor->parent_id);
            }
        }

        return (int) $parent->id;
    }
}
