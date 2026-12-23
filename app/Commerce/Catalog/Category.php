<?php

namespace App\Commerce\Catalog;

use App\Platform\Organizations\BelongsToOrganization;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Category extends Model
{
    use BelongsToOrganization, HasUlids;

    protected $table = 'commerce_categories';

    protected $fillable = ['name', 'parent_id'];

    protected static function booted(): void
    {
        // A busca da cidade usa o nome da categoria: mudou o nome, atualiza os produtos dela e das subcategorias.
        static::updated(function (self $category) {
            if (! $category->wasChanged(['name', 'parent_id'])) {
                return;
            }
            Product::whereIn('category_id', self::where('parent_id', $category->id)->pluck('id')->push($category->id))
                ->chunkById(200, fn ($products) => $products->each(function (Product $p) {
                    $p->timestamps = false;
                    $p->forceFill(['search_text' => $p->buildSearchText()])->saveQuietly();
                }));
        });
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    /** "Roupas › Camisetas" */
    public function fullName(): string
    {
        return $this->parent ? $this->parent->name.' › '.$this->name : $this->name;
    }
}
