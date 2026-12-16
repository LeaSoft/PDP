<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Files of progress entries live on the private disk; their rows go with the
 * entry (foreign key cascade). Before an entry, skill, PDP or account is deleted,
 * paths() collects its files; remove() takes them off the disk once the deletion
 * went through: right away outside a transaction, after the commit inside one
 * (a rolled-back delete keeps them).
 */
class ProgressFiles
{
    public const DISK = 'local';

    /**
     * @param  'entry'|'skill'|'pdp'|'user'  $by
     * @return list<string>
     */
    public static function paths(string $by, array|int $ids): array
    {
        $ids = array_values(array_filter(array_map('intval', (array) $ids)));
        if (! $ids) {
            return [];
        }
        $q = DB::table('pdp_progress_files as f')
            ->join('pdp_skill_criterion_progress as e', 'e.id', '=', 'f.progress_id');
        match ($by) {
            'entry' => $q->whereIn('e.id', $ids),
            'skill' => $q->whereIn('e.pdp_skill_id', $ids),
            'pdp' => $q->join('pdp_skills as s', 's.id', '=', 'e.pdp_skill_id')->whereIn('s.pdp_id', $ids),
            // The account's own PDPs (they go with it); entries on others' PDPs stay
            'user' => $q->join('pdp_skills as s', 's.id', '=', 'e.pdp_skill_id')
                ->join('pdps as p', 'p.id', '=', 's.pdp_id')->whereIn('p.user_id', $ids),
        };

        return $q->pluck('f.path')->all();
    }

    /** Call after the rows are deleted. */
    public static function remove(array $paths): void
    {
        if ($paths) {
            DB::afterCommit(fn () => Storage::disk(self::DISK)->delete($paths));
        }
    }

    /**
     * For a model: collected while deleting, removed once deleted.
     *
     * @param  'entry'|'skill'|'pdp'|'user'  $by
     */
    public static function bind(string $modelClass, string $by): void
    {
        $pending = new \WeakMap;
        $modelClass::deleting(function ($model) use ($by, $pending) {
            // A soft delete (a PDP can be restored) keeps its files
            if (method_exists($model, 'isForceDeleting') && ! $model->isForceDeleting()) {
                return;
            }
            $pending[$model] = self::paths($by, $model->getKey());
        });
        $modelClass::deleted(function ($model) use ($pending) {
            self::remove($pending[$model] ?? []);
            unset($pending[$model]);
        });
    }
}
