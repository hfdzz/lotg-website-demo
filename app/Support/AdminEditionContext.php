<?php

namespace App\Support;

use App\Models\Edition;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class AdminEditionContext
{
    public static function category(Request $request): ?LotgCategory
    {
        $value = $request->query('category');
        if ($value === null) {
            return null;
        }

        $category = is_string($value) ? LotgCategory::tryFrom($value) : null;
        abort_if($category === null, 404);

        return $category;
    }

    public static function editions(LotgCategory $category): Builder
    {
        return Edition::query()->forCategory($category)
            ->orderByDesc('is_active')
            ->orderByDesc('year_start')
            ->orderByDesc('year_end')
            ->orderByDesc('id');
    }

    public static function requestedEdition(Request $request, ?LotgCategory $category): ?Edition
    {
        if (! $request->filled('edition')) {
            return null;
        }

        return Edition::query()
            ->when($category, fn (Builder $query) => $query->forCategory($category))
            ->findOrFail($request->integer('edition'));
    }

    public static function openContent(Request $request, string $route): RedirectResponse
    {
        $category = self::category($request);
        $edition = self::requestedEdition($request, $category);
        $category ??= $edition?->category;

        if (! $category) {
            return redirect()->route('admin.home');
        }

        $edition ??= Edition::current($category) ?? self::editions($category)->first();

        return $edition
            ? redirect()->route($route, ['edition' => $edition])
            : redirect()->route('admin.home', ['category' => $category->value]);
    }
}
