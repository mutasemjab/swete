<?php

namespace App\Http\Controllers\Accounting;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

trait FiltersClientLists
{
    private function clientList(Request $request, Builder $query, string $groupColumn): LengthAwarePaginator
    {
        $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'group_id' => ['nullable', 'regex:/^(?:none|[1-9][0-9]*)$/'],
        ]);

        if ($request->filled('group_id')) {
            if ($request->input('group_id') === 'none') {
                $query->whereNull($groupColumn);
            } else {
                $query->where($groupColumn, $request->input('group_id'));
            }
        }

        if ($request->filled('search')) {
            $term = '%'.$request->input('search').'%';
            $query->where(fn ($q) => $q->where('name', 'like', $term)
                ->orWhere('name_en', 'like', $term)
                ->orWhere('code', 'like', $term)
                ->orWhere('phone', 'like', $term)
                ->orWhere('email', 'like', $term)
                ->orWhereHas('group', fn ($group) => $group->where('name', 'like', $term)
                    ->orWhere('name_en', 'like', $term)));
        }

        return $query->orderBy('name')->orderBy('id')->paginate(20)->withQueryString();
    }
}
