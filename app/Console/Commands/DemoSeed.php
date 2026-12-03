<?php

namespace App\Console\Commands;

use App\Models\Department;
use App\Models\Process;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use App\Models\WikiSpace;
use App\Services\Requests;
use App\Services\Tasks;
use App\Wiki\Pages;
use Illuminate\Console\Command;

/** Sample projects and tasks for the fictional demo pack (never for a real company). */
class DemoSeed extends Command
{
    protected $signature = 'demo:seed';

    protected $description = 'Create sample projects and tasks for the demo pack';

    public function handle(Tasks $tasks): int
    {
        if (setting('pack.slug') !== 'demo') {
            $this->error('Only for the demo pack (php artisan pack:install packs/demo).');

            return self::FAILURE;
        }
        if (Project::exists()) {
            $this->warn('There are projects already; nothing done.');

            return self::SUCCESS;
        }

        $u = fn (string $local) => User::where('email', $local.'@helios-foods.example')->firstOrFail();
        $d = fn (string $key) => Department::where('key', $key)->firstOrFail();
        $day = fn (int $n) => today_local()->addDays($n)->format('Y-m-d');
        auth()->setUser($u('manager'));

        $make = function (array $p, array $departments, array $list) use ($tasks, $u, $d, $day) {
            $project = Project::create($p);
            $project->members()->create(['member_type' => 'user', 'member_id' => $project->owner_id, 'role' => 'lead']);
            foreach ($departments as $key) {
                $project->members()->create(['member_type' => 'department', 'member_id' => $d($key)->id, 'role' => 'editor']);
            }
            $statuses = $project->statuses->keyBy('key');
            $created = [];
            foreach ($list as $i => $t) {
                $data = [
                    'title' => $t[0],
                    'department_id' => isset($t[1]) ? $d($t[1])->id : null,
                    'assignee_id' => isset($t[2]) ? $u($t[2])->id : null,
                    'start_date' => isset($t[3]) ? $day($t[3]) : null,
                    'due_date' => isset($t[4]) ? $day($t[4]) : null,
                    'status_id' => $statuses[$t[5] ?? 'open']->id,
                    'priority' => $t[6] ?? 'normal',
                    'parent_id' => isset($t[7]) ? $created[$t[7]]->id : null,
                ];
                $created[$i] = $tasks->create($project, $data, $u('manager'));
                if (isset($t[8])) {
                    $created[$i]->dependencies()->attach($created[$t[8]]->id);
                }
            }

            return $project;
        };

        $make([
            'key' => 'GRA', 'title' => 'Νέα μπάρα δημητριακών με μέλι', 'color' => '#F08A24', 'owner_id' => $u('manager')->id,
            'status' => 'active', 'start_date' => $day(-20), 'due_date' => $day(60),
            'description' => "Μπάρα 40 g για λιανική, χωρίς προσθήκη ζάχαρης.\nΣτόχος: δείγματα σε 3 εβδομάδες.",
            'next_action' => 'Σύσκεψη ομάδας για κοστολόγηση', 'next_action_due' => $day(3),
        ], ['rnd', 'production', 'procurement', 'quality'], [
            ['Αξιολόγηση αιτήματος & εφικτότητα συνταγής', 'rnd', 'manager', -20, -12, 'done'],
            ['Ανάπτυξη δείγματος', 'rnd', 'manager', -10, 5, 'doing', 'high', null, 0],
            ['Δοκιμές γεύσης με panel', 'rnd', null, -2, 4, 'open', 'normal', 1],
            ['Τεχνικό φύλλο προϊόντος', 'rnd', null, 6, 14, 'open', 'normal', null, 1],
            ['Παραγωγική εφικτότητα (γραμμή, ταχύτητα)', 'production', 'production', -5, -1, 'doing', 'high'],
            ['Προσφορές υλικού συσκευασίας', 'procurement', 'procurement', -8, 2, 'blocked', 'urgent'],
            ['Κόστος πρώτων υλών', 'procurement', null, 0, 9, 'open'],
            ['Έλεγχος ισχυρισμών & αλλεργιογόνων', 'quality', 'quality', 3, 12, 'open', 'normal', null, 1],
            ['Βιομηχανική δοκιμή', 'production', null, 20, 30, 'open', 'normal', null, 4],
        ]);

        $make([
            'key' => 'ERP', 'title' => 'Αναβάθμιση ERP αποθήκης', 'color' => '#2563EB', 'owner_id' => $u('admin')->id,
            'status' => 'active', 'start_date' => $day(-30), 'due_date' => $day(45), 'visibility' => 'public',
            'next_action' => 'Εκπαίδευση χρηστών αποθήκης', 'next_action_due' => $day(-1),
        ], ['it', 'logistics'], [
            ['Καταγραφή απαιτήσεων αποθήκης', 'logistics', 'logistics', -30, -20, 'done'],
            ['Δοκιμαστικό περιβάλλον', 'it', 'admin', -18, -8, 'done'],
            ['Μεταφορά δεδομένων αποθεμάτων', 'it', 'admin', -6, 7, 'doing', 'high', null, 1],
            ['Barcode scanners: παραγγελία', 'it', null, -3, -1, 'open', 'high'],
            ['Εκπαίδευση χρηστών', 'logistics', null, 8, 15, 'open', 'normal', null, 2],
            ['Go-live', 'it', 'admin', 40, 45, 'open', 'urgent', null, 4],
        ]);

        $make([
            'key' => 'BRC', 'title' => 'Επιθεώρηση BRCGS 2027', 'color' => '#16A34A', 'owner_id' => $u('quality')->id,
            'status' => 'planned', 'start_date' => $day(10), 'due_date' => $day(120),
        ], ['quality', 'production'], [
            ['Εσωτερική επιθεώρηση', 'quality', 'quality', 10, 25, 'open'],
            ['Ενημέρωση HACCP', 'quality', null, 15, 40, 'open'],
            ['Εκπαίδευση προσωπικού παραγωγής', 'production', 'production', 30, 50, 'open'],
        ]);

        // Sample requests through the demo process.
        if ($process = Process::where('key', 'product-request')->first()) {
            $requests = app(Requests::class);
            $base = ['kind' => 'Νέο', 'customer' => 'Μάρκετ Βορρά', 'market' => 'Ελλάδα', 'annual_volume' => '120.000 τεμ', 'priority' => 'Υψηλή'];
            $a = $requests->submit($process, $base + ['product' => 'Κράκερ ολικής με σουσάμι', 'description' => 'Κράκερ 150 g σε doypack, χωρίς φοινικέλαιο.',
                'claims' => ['Vegan'], 'target_price' => '0,85 €/τεμ', 'sample_date' => $day(20), 'notes' => 'Πελάτης με προοπτική για 3 κωδικούς.'], [], $u('sales'));
            $requests->formTeam($a, ['rnd' => $u('manager')->id, 'production' => $u('production')->id, 'procurement' => null, 'quality' => null], $u('manager'));
            $requests->setStage($a, 'costing', $u('manager'));
            $a->update(['next_action' => 'Σύσκεψη ομάδας για κόστος υλικών', 'next_action_due' => $day(4)]);
            $requests->submit($process, $base + ['product' => 'Μείγμα ξηρών καρπών με cranberry', 'description' => 'Σακουλάκι 40 g για HORECA.',
                'sample_date' => $day(30), 'priority' => 'Κανονική'], [], $u('sales'));
        }

        // Some logged time on the started tasks (a few hours a day over the last week).
        foreach (Task::whereNotNull('assignee_id')->whereNotNull('start_date')->where('start_date', '<=', $day(0))->with('project')->get() as $i => $task) {
            foreach ([1, 2, 4, 6] as $j => $ago) {
                TimeEntry::create([
                    'user_id' => $task->assignee_id, 'project_id' => $task->project_id, 'task_id' => $task->id, 'task_code' => $task->code(),
                    'work_date' => $day(-$ago), 'minutes' => 30 * (1 + ($i + $j) % 5), 'source' => 'manual',
                ]);
            }
            if ($task->estimate_hours === null) {
                $task->update(['estimate_hours' => 2 + ($i % 4) * 2]);
            }
        }

        // Wiki: a company space written by Quality, and notes in the GRA project wiki.
        $p = fn (string ...$lines) => array_map(fn ($t) => ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $t]]], $lines);
        $h = fn (string $t) => ['type' => 'heading', 'attrs' => ['level' => 2], 'content' => [['type' => 'text', 'text' => $t]]];
        $list = fn (string $type, array $items, bool $checks = false) => ['type' => $type, 'content' => array_map(fn ($i) => [
            'type' => $checks ? 'taskItem' : 'listItem', 'attrs' => $checks ? ['checked' => $i[1]] : null,
            'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $checks ? $i[0] : $i]]]],
        ], $items)];
        $pages = app(Pages::class);
        $guides = WikiSpace::create(['key' => 'odigoi', 'name' => ['el' => 'Οδηγοί & διαδικασίες', 'en' => 'Guides & procedures'],
            'description' => 'Πώς δουλεύουμε: παραλαβές, ποιότητα, εργαλεία.', 'color' => '#16A34A', 'visibility' => 'company']);
        $guides->members()->create(['member_type' => 'department', 'member_id' => $d('quality')->id, 'role' => 'editor']);
        $intake = $pages->create($guides, 'Έλεγχος παραλαβής πρώτων υλών', ['type' => 'doc', 'content' => [
            ...$p('Ισχύει για κάθε παραλαβή στην αποθήκη πρώτων υλών.'),
            $h('Βήματα'),
            $list('orderedList', ['Έλεγχος θερμοκρασίας οχήματος (έως 4°C για ψυχόμενα).', 'Έλεγχος συσκευασίας και ετικέτας.', 'Δειγματοληψία σύμφωνα με το πλάνο.']),
            $h('Πίνακας ορίων'),
            ['type' => 'table', 'content' => array_map(fn ($row, $i) => ['type' => 'tableRow', 'content' => array_map(fn ($c) => [
                'type' => $i === 0 ? 'tableHeader' : 'tableCell', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $c]]]],
            ], $row)], [['Υλικό', 'Θερμοκρασία', 'Υγρασία'], ['Βρώμη', 'Περιβάλλοντος', '≤ 12%'], ['Μέλι', 'Περιβάλλοντος', '≤ 18%']], [0, 1, 2])],
        ]], $u('quality'));
        $pages->create($guides, 'Νέος συνάδελφος: πρώτη εβδομάδα', ['type' => 'doc', 'content' => [
            ...$p('Καλώς ήρθες! Ξεκίνα από τον [[Έλεγχος παραλαβής πρώτων υλών]].'),
            $list('taskList', [['Λογαριασμός Microsoft 365', true], ['Εκπαίδευση ασφάλειας τροφίμων', false], ['Γνωριμία με την παραγωγή', false]], true),
        ]], $u('quality'));
        $gra = WikiSpace::forProject(Project::where('key', 'GRA')->first());
        $pages->create($gra, 'Σημειώσεις συναντήσεων', ['type' => 'doc', 'content' => [
            $h('Εβδομάδα 1'),
            ...$p('Συμφωνήθηκε στόχος 40 g χωρίς προσθήκη ζάχαρης. Η παραγωγική εφικτότητα (GRA-5) είναι σε εξέλιξη.', 'Επόμενο βήμα: δείγματα για panel γεύσης.'),
        ]], $u('manager'));

        $this->info('Sample projects created: GRA, ERP, BRC, plus two requests.');

        return self::SUCCESS;
    }
}
