<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Edition;
use App\Models\MediaAsset;
use App\Support\AdminEditionContext;
use App\Support\LotgCategory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class AdminHomeController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('access-admin');

        $category = AdminEditionContext::category($request);
        $selectedEdition = AdminEditionContext::requestedEdition($request, $category);
        $category ??= $selectedEdition?->category;

        if (! $category) {
            $categories = collect(LotgCategory::cases())->map(fn (LotgCategory $sport) => [
                'category' => $sport,
                'activeEdition' => Edition::current($sport),
            ]);

            return view('admin.home', [
                'categories' => $categories,
                'canManageMedia' => $request->user()->can('viewAny', MediaAsset::class),
            ]);
        }

        $activeEdition = Edition::current($category);
        $editions = AdminEditionContext::editions($category)->get();

        return view('admin.category', [
            'category' => $category,
            'activeEdition' => $activeEdition,
            'editions' => $editions,
            'selectedEdition' => $selectedEdition ?? $activeEdition ?? $editions->first(),
        ]);
    }
}
