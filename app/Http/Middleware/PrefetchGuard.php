<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The browser fetches a page ahead when the pointer rests on its link (layouts/app: <script type="speculationrules">,
 * the request marked "Sec-Purpose: prefetch"). Only pages that just show data may be fetched that way: anything else
 * - a download, an export, a page that marks something read (a project's ความคิดเห็น tab) - is refused here, and the
 * browser then loads it the usual way when it is really clicked.
 */
class PrefetchGuard
{
    /** Route names (or prefixes ending in ".") whose GET only reads. */
    private const PAGES = [
        'dashboard', 'projects.index', 'projects.show', 'cabinets.index', 'cabinets.show', 'deliveries.index',
        'assignments.index', 'planning.board', 'notifications.index', 'trash.index', 'cabinet-templates.index',
        'cabinet-templates.show', 'reports.ceo', 'reports.parts', 'reports.projects', 'reports.today', 'reports.year',
        'status-report.show', 'settings.index', 'profile.edit',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if (! str_contains((string) $request->header('Sec-Purpose'), 'prefetch')) {
            return $next($request);
        }

        $name = (string) $request->route()?->getName();
        $ok = $request->isMethod('GET')
            && in_array($name, self::PAGES, true)
            && $request->query('tab') !== 'comment';   // landing on that tab reads the project's comments (CommentReads)

        return $ok ? $next($request) : response('', 503, ['Cache-Control' => 'no-store']);
    }
}
