<?php

namespace App\Processes;

use App\Models\Project;
use App\Models\User;

/** The answers of a request that a given person may see, grouped by form step (ΛΑ-11). */
class RequestView
{
    public static function sections(Project $project, User $user): array
    {
        $def = $project->definition();
        if (! $def) {
            return [];
        }
        $all = $project->seesAllRequestData($user);
        $mine = $project->teamDepartmentKeysFor($user);
        $data = (array) $project->request_data;

        $sections = [];
        foreach ($def->steps() as $step) {
            $rows = [];
            foreach ($step['fields'] as $f) {
                if (! $def->fieldVisible($f, $mine, $all)) {
                    continue;
                }
                $value = $def->display($f, $data[$f['key']] ?? null);
                if ($value === '') {
                    continue;
                }
                $rows[] = ['key' => $f['key'], 'label' => loc($f['label']), 'value' => $value, 'type' => $f['type'], 'private' => $f['departments'] === []];
            }
            if ($rows) {
                $sections[] = ['name' => loc($step['name']), 'rows' => $rows];
            }
        }

        return $sections;
    }
}
