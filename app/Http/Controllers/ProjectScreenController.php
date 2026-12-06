<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\ProjectScreen;
use App\Services\ProjectStudio;

/**
 * Serves the AI generated UI screens of the project studio.
 */
class ProjectScreenController extends Controller
{
    /**
     * The clickable preview shown in the studio iframe. The CSP "sandbox" directive gives the
     * page an opaque origin even when it is opened directly, so it can never use the user's session.
     */
    public function preview(string $slug, int $screen)
    {
        $item = $this->findScreen($slug, $screen);

        return response(ProjectStudio::previewDocument((string) $item->code, $item->project->ui_style), 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Content-Security-Policy' => 'sandbox allow-scripts; ' . ProjectStudio::PREVIEW_CSP,
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'no-referrer',
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }

    protected function findScreen(string $slug, int $screenId): ProjectScreen
    {
        $project = Project::where('slug', $slug)
            ->whereIn('workspace_id', auth()->user()->workspaces()->pluck('workspaces.id'))
            ->firstOrFail();

        $screen = $project->screens()->whereKey($screenId)->where('status', 'ready')->firstOrFail();
        $screen->setRelation('project', $project);

        return $screen;
    }
}
