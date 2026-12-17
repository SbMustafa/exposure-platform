<?php

namespace App\Http\Controllers\Org;

use App\Http\Controllers\Controller;
use App\Support\Workspace;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AuditLogController extends Controller
{
    public function index(Request $request, Workspace $ws): View|StreamedResponse
    {
        abort_unless($ws->isOrganization(), 404);
        $ws->authorize('view_audit_log');
        $f = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'from' => ['nullable', 'date'], 'to' => ['nullable', 'date'], 'format' => ['nullable', 'in:csv']]);

        $query = $ws->organization->auditLogs()->with('user')
            ->when($f['q'] ?? null, fn ($q, $v) => $q->where(fn ($w) => $w->where('action', 'like', "%{$v}%")->orWhere('target', 'like', "%{$v}%")))
            ->when($f['from'] ?? null, fn ($q, $v) => $q->where('created_at', '>=', $v))
            ->when($f['to'] ?? null, fn ($q, $v) => $q->where('created_at', '<=', Carbon::parse($v)->endOfDay()))
            ->latest('created_at')->latest('id');

        if (($f['format'] ?? null) === 'csv') {
            return response()->streamDownload(function () use ($query) {
                $out = fopen('php://output', 'w');
                fwrite($out, "\xEF\xBB\xBF");
                fputcsv($out, ['date', 'user', 'action', 'target', 'ip', 'details'], ';');
                $query->lazy(500)->each(function ($log) use ($out) {
                    $row = [$log->created_at->toIso8601String(), $log->user?->email, $log->action, $log->target, $log->ip, json_encode($log->meta)];
                    fputcsv($out, array_map(fn ($v) => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'".$v : $v, $row), ';');
                });
                fclose($out);
            }, 'journal-audit-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=utf-8']);
        }

        return view('org.audit', ['logs' => $query->paginate(50)->withQueryString(), 'filters' => $f]);
    }
}
