<?php

namespace App\Models\Scopes;

use App\Models\Document;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Templates of recurring documents are hidden documents: every query on Document skips them. Only the places
 * listed in CLAUDE.md see them, through Document::withTemplates() (ArchTest). Joins and raw SQL are not scoped.
 *
 * @implements Scope<Document>
 */
final class ExcludeTemplates implements Scope
{
    /** @param  Builder<covariant Document>  $builder */
    public function apply(Builder $builder, Model $model): void
    {
        $builder->where($model->qualifyColumn('is_template'), false);
    }
}
