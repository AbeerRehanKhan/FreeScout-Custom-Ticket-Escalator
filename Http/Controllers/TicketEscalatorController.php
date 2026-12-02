<?php

namespace Modules\TicketEscalator\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use App\User;
use App\Mailbox;

class TicketEscalatorController extends Controller
{
    private function getStoragePath()
    {
        return storage_path('app/ticketescalator_rules.json');
    }

    public function index()
    {
        if (!auth()->user()->isAdmin()) {
            abort(403);
        }

        $path = $this->getStoragePath();
        $data = file_exists($path) ? (json_decode(file_get_contents($path), true) ?: []) : [];

        $enabled = !empty($data['enabled']);
        $rules   = $data['rules'] ?? [
            [
                'mailbox_id'         => '',
                'timeout_days'       => 2,
                'timer_basis'        => 'created_at',
                'status_scope'       => 'active_pending',
                'escalation_user_id' => '',
                'add_note'           => true,
            ]
        ];

        $users = User::where('status', 1)->orderBy('first_name')->get();
        $mailboxes = Mailbox::orderBy('name')->get();

        return view('ticketescalator::index', compact('enabled', 'rules', 'users', 'mailboxes'));
    }

    public function save(Request $request)
    {
        if (!auth()->user()->isAdmin()) {
            abort(403);
        }

        $mailboxIds   = $request->input('mailbox_ids', []);
        $timeouts     = $request->input('timeout_days', []);
        $timerBases   = $request->input('timer_bases', []);
        $statusScopes = $request->input('status_scopes', []);
        $userIds      = $request->input('escalation_user_ids', []);
        $addNotes     = $request->input('add_notes', []);

        $rules = [];
        foreach ($timeouts as $i => $days) {
            $numDays = (int) $days;
            $uid     = (int) ($userIds[$i] ?? 0);

            if ($numDays > 0 && $uid > 0) {
                $rules[] = [
                    'mailbox_id'         => $mailboxIds[$i] ?? '',
                    'timeout_days'       => $numDays,
                    'timer_basis'        => $timerBases[$i] ?? 'created_at',
                    'status_scope'       => $statusScopes[$i] ?? 'active_pending',
                    'escalation_user_id' => $uid,
                    'add_note'           => isset($addNotes[$i]) && $addNotes[$i] === '1',
                ];
            }
        }

        $payload = [
            'enabled' => $request->has('enabled'),
            'rules'   => $rules,
        ];

        file_put_contents($this->getStoragePath(), json_encode($payload, JSON_PRETTY_PRINT));

        \Session::flash('flash_success_floating', __('SLA escalation rules saved successfully.'));
        return redirect()->route('ticketescalator.index');
    }
}
