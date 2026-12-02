<?php

namespace Modules\TicketEscalator\Providers;

use Illuminate\Support\ServiceProvider;
use App\Conversation;
use App\Thread;
use Carbon\Carbon;

define('TICKET_ESCALATOR', 'ticketescalator');

class TicketEscalatorServiceProvider extends ServiceProvider
{
    public function boot()
    {
        $this->loadRoutesFrom(__DIR__ . '/../Http/routes.php');
        $this->loadViewsFrom(__DIR__ . '/../Resources/views', 'ticketescalator');
        $this->registerHooks();
    }

    public function registerHooks()
    {
        // 1. Add "SLA Escalation" link to Manage menu for Admins
        \Eventy::addAction('menu.manage.after_mailboxes', function () {
            if (auth()->check() && auth()->user()->isAdmin()) {
                $active = request()->is('manage/ticket-escalator*') ? 'class="active"' : '';
                echo '<li ' . $active . '><a href="' . route('ticketescalator.index') . '">' . __('SLA Escalation') . '</a></li>';
            }
        });

        // 2. Run escalation rules every minute via FreeScout's scheduler
        \Eventy::addAction('schedule', function ($schedule) {
            $schedule->call(function () {
                $this->processEscalationRules();
            })->everyMinute();
        });
    }

    public function processEscalationRules()
    {
        $path = storage_path('app/ticketescalator_rules.json');
        if (!file_exists($path)) {
            return;
        }

        $data = json_decode(file_get_contents($path), true) ?: [];
        if (empty($data['enabled']) || empty($data['rules'])) {
            return;
        }

        $mailboxesToRefresh = [];

        foreach ($data['rules'] as $rule) {
            $timeoutDays      = (int) ($rule['timeout_days'] ?? 0);
            $escalationUserId = (int) ($rule['escalation_user_id'] ?? 0);
            $mailboxId        = $rule['mailbox_id'] ?? '';
            $timerBasis       = $rule['timer_basis'] ?? 'created_at';
            $statusScope      = $rule['status_scope'] ?? 'active_pending';
            $addNote          = !empty($rule['add_note']);

            if ($timeoutDays <= 0 || $escalationUserId <= 0) {
                continue;
            }

            $cutoffTime = Carbon::now()->subDays($timeoutDays);

            if ($statusScope === 'active') {
                $statuses = [Conversation::STATUS_ACTIVE];
            } elseif ($statusScope === 'pending') {
                $statuses = [Conversation::STATUS_PENDING];
            } else {
                $statuses = [Conversation::STATUS_ACTIVE, Conversation::STATUS_PENDING];
            }

            $query = Conversation::whereIn('status', $statuses)
                ->where(function ($q) use ($escalationUserId) {
                    $q->whereNull('user_id')
                      ->orWhere('user_id', '!=', $escalationUserId);
                });

            if ($mailboxId !== '') {
                $query->where('mailbox_id', (int) $mailboxId);
            }

            if ($timerBasis === 'last_reply_at') {
                $query->where(function ($q) use ($cutoffTime) {
                    $q->where(function ($sub) use ($cutoffTime) {
                        $sub->whereNotNull('last_reply_at')
                            ->where('last_reply_at', '<=', $cutoffTime);
                    })->orWhere(function ($sub) use ($cutoffTime) {
                        $sub->whereNull('last_reply_at')
                            ->where('created_at', '<=', $cutoffTime);
                    });
                });
            } else {
                $query->where('created_at', '<=', $cutoffTime);
            }

            $overdueConversations = $query->get();

            foreach ($overdueConversations as $conversation) {
                if (method_exists($conversation, 'assign')) {
                    $conversation->assign($escalationUserId);
                } else {
                    $conversation->user_id = $escalationUserId;
                    $conversation->save();
                    \Eventy::action('conversation.assigned', $conversation, null);
                }

                if ($addNote && class_exists(Thread::class)) {
                    $note = new Thread();
                    $note->conversation_id = $conversation->id;
                    $note->type = Thread::TYPE_NOTE;
                    $dayLabel = $timeoutDays === 1 ? 'day' : 'days';
                    $note->body = 'Auto-escalated: Ticket exceeded the ' . $timeoutDays . '-' . $dayLabel . ' resolution timer.';
                    $note->source_via = Thread::PERSON_USER;
                    $note->created_by_user_id = $escalationUserId;
                    $note->save();
                }

                if ($conversation->mailbox) {
                    $mailboxesToRefresh[$conversation->mailbox->id] = $conversation->mailbox;
                }
            }
        }

        foreach ($mailboxesToRefresh as $mailbox) {
            if (method_exists($mailbox, 'updateFoldersCounters')) {
                $mailbox->updateFoldersCounters();
            }
        }
    }

    public function register()
    {
        //
    }
}
