<?php

namespace App\Http\Controllers\Gestion\Admin;

use App\Actions\Catalog\SaveTopping;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ToppingRequest;
use App\Models\Topping;
use App\Models\ToppingCategory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Toppings (CAT-03) with an optional category filter. No destroy: they are
 * deactivated (CAT-05).
 */
class ToppingController extends Controller
{
    public function index(Request $request): View
    {
        $categories = ToppingCategory::ordered()->get();
        $current = $categories->firstWhere('code', $request->query('categoria'));

        $toppings = Topping::ordered()
            ->with(['categories' => fn ($query) => $query->ordered()])
            ->when($current, fn ($query) => $query->whereHas('categories', fn ($q) => $q->whereKey($current->id)))
            ->get();

        return view('gestion.admin.catalog.toppings.index', compact('toppings', 'categories', 'current'));
    }

    public function create(): View
    {
        return view('gestion.admin.catalog.toppings.create', [
            'topping' => new Topping(['is_active' => true, 'sort_order' => 0]),
            'categories' => ToppingCategory::ordered()->get(),
        ]);
    }

    public function store(ToppingRequest $request, SaveTopping $saveTopping): RedirectResponse
    {
        $topping = $saveTopping->handle(new Topping, $request->toppingData(), $request->categoryIds());

        return redirect()->route('admin.toppings.index')->with('status', "Se creó el topping {$topping->name}.");
    }

    public function edit(Topping $topping): View
    {
        return view('gestion.admin.catalog.toppings.edit', [
            'topping' => $topping->load('categories'),
            'categories' => ToppingCategory::ordered()->get(),
        ]);
    }

    public function update(ToppingRequest $request, Topping $topping, SaveTopping $saveTopping): RedirectResponse
    {
        $saveTopping->handle($topping, $request->toppingData(), $request->categoryIds());

        return redirect()->route('admin.toppings.index')->with('status', "Se guardó el topping {$topping->name}.");
    }
}
