@extends('layouts.app')

@section('title_full', __('SLA Ticket Escalation'))

@section('content')
<div class="section-heading">
    {{ __('SLA Ticket Escalation Management') }}
</div>

<div class="row-container">
    <div class="row">
        <div class="col-md-12">
            <div class="panel panel-default">
                <div class="panel-body">
                    <p class="text-muted">
                        {{ __('Configure automatic escalation timers per mailbox. If a ticket is not closed within the specified number of days, it will be reassigned to the chosen escalation agent.') }}
                    </p>

                    <form method="POST" action="{{ route('ticketescalator.save') }}">
                        {{ csrf_field() }}

                        <div class="checkbox" style="margin-bottom: 20px;">
                            <label>
                                <input type="checkbox" name="enabled" value="1" {{ $enabled ? 'checked' : '' }}>
                                <strong>{{ __('Enable Automatic Ticket Escalation') }}</strong>
                            </label>
                        </div>

                        <div class="table-responsive">
                            <table class="table table-bordered" id="escalation-table">
                                <thead>
                                    <tr>
                                        <th style="width: 18%;">{{ __('Mailbox') }}</th>
                                        <th style="width: 12%;">{{ __('Timer (Days)') }}</th>
                                        <th style="width: 18%;">{{ __('Count Timer From') }}</th>
                                        <th style="width: 16%;">{{ __('Ticket Statuses') }}</th>
                                        <th style="width: 20%;">{{ __('Escalate To Agent') }}</th>
                                        <th style="width: 10%; text-align: center;">{{ __('Add Note') }}</th>
                                        <th style="width: 6%; text-align: center;">{{ __('Remove') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($rules as $idx => $rule)
                                        <tr class="rule-row">
                                            <td>
                                                <select name="mailbox_ids[]" class="form-control">
                                                    <option value="">{{ __('All Mailboxes') }}</option>
                                                    @foreach($mailboxes as $mb)
                                                        <option value="{{ $mb->id }}" {{ (string)($rule['mailbox_id'] ?? '') === (string)$mb->id ? 'selected' : '' }}>
                                                            {{ $mb->name }}
                                                        </option>
                                                    @endforeach
                                                </select>
                                            </td>
                                            <td>
                                                <input type="number" name="timeout_days[]" class="form-control" min="1" value="{{ $rule['timeout_days'] ?? 2 }}" required>
                                            </td>
                                            <td>
                                                <select name="timer_bases[]" class="form-control">
                                                    <option value="created_at" {{ ($rule['timer_basis'] ?? '') === 'created_at' ? 'selected' : '' }}>
                                                        {{ __('Ticket Created Time') }}
                                                    </option>
                                                    <option value="last_reply_at" {{ ($rule['timer_basis'] ?? '') === 'last_reply_at' ? 'selected' : '' }}>
                                                        {{ __('Last Customer Reply') }}
                                                    </option>
                                                </select>
                                            </td>
                                            <td>
                                                <select name="status_scopes[]" class="form-control">
                                                    <option value="active_pending" {{ ($rule['status_scope'] ?? '') === 'active_pending' ? 'selected' : '' }}>
                                                        {{ __('Active & Pending') }}
                                                    </option>
                                                    <option value="active" {{ ($rule['status_scope'] ?? '') === 'active' ? 'selected' : '' }}>
                                                        {{ __('Active Only') }}
                                                    </option>
                                                    <option value="pending" {{ ($rule['status_scope'] ?? '') === 'pending' ? 'selected' : '' }}>
                                                        {{ __('Pending Only') }}
                                                    </option>
                                                </select>
                                            </td>
                                            <td>
                                                <select name="escalation_user_ids[]" class="form-control" required>
                                                    <option value="">{{ __('-- Select Agent --') }}</option>
                                                    @foreach($users as $u)
                                                        <option value="{{ $u->id }}" {{ (int)($rule['escalation_user_id'] ?? 0) === (int)$u->id ? 'selected' : '' }}>
                                                            {{ $u->getFullName() }} (ID: {{ $u->id }})
                                                        </option>
                                                    @endforeach
                                                </select>
                                            </td>
                                            <td style="text-align: center; vertical-align: middle;">
                                                <input type="hidden" name="add_notes[{{ $idx }}]" value="0">
                                                <input type="checkbox" class="note-checkbox" name="add_notes[{{ $idx }}]" value="1" {{ !empty($rule['add_note']) ? 'checked' : '' }}>
                                            </td>
                                            <td style="text-align: center; vertical-align: middle;">
                                                <button type="button" class="btn btn-danger btn-sm remove-row">&times;</button>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>

                        <div class="form-group" style="margin-top: 15px;">
                            <button type="button" class="btn btn-default" id="add-escalation-btn">
                                <i class="glyphicon glyphicon-plus"></i> {{ __('Add Escalation Rule') }}
                            </button>
                            <button type="submit" class="btn btn-primary pull-right">
                                {{ __('Save Escalation Rules') }}
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<script nonce="{{ method_exists('\Helper', 'cspNonce') ? \Helper::cspNonce() : '' }}">
document.addEventListener('DOMContentLoaded', function () {
    var tableBody = document.querySelector('#escalation-table tbody');
    var addBtn = document.getElementById('add-escalation-btn');

    function reindexNotes() {
        var rows = tableBody.querySelectorAll('tr.rule-row');
        rows.forEach(function (row, idx) {
            var hidden = row.querySelector('input[type="hidden"]');
            var checkbox = row.querySelector('.note-checkbox');
            if (hidden) hidden.name = 'add_notes[' + idx + ']';
            if (checkbox) checkbox.name = 'add_notes[' + idx + ']';
        });
    }

    addBtn.addEventListener('click', function () {
        var firstRow = tableBody.querySelector('tr.rule-row');
        if (!firstRow) return;
        var newRow = firstRow.cloneNode(true);
        newRow.querySelectorAll('select').forEach(function (sel) { sel.selectedIndex = 0; });
        var numInput = newRow.querySelector('input[type="number"]');
        if (numInput) numInput.value = 2;
        var noteCheckbox = newRow.querySelector('.note-checkbox');
        if (noteCheckbox) noteCheckbox.checked = true;
        tableBody.appendChild(newRow);
        reindexNotes();
    });

    tableBody.addEventListener('click', function (e) {
        if (e.target.classList.contains('remove-row')) {
            var rows = tableBody.querySelectorAll('tr.rule-row');
            if (rows.length > 1) {
                e.target.closest('tr').remove();
                reindexNotes();
            }
        }
    });
});
</script>
@endsection
