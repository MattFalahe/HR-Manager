<?php

namespace HrManager\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;
use HrManager\Http\Controllers\Traits\ScopesCorporationAccess;
use HrManager\Models\Application;
use HrManager\Models\Note;
use HrManager\Models\Setting;
use HrManager\Services\NotificationService;

class NoteController extends Controller
{
    use ScopesCorporationAccess;

    /**
     * Whether notes may be marked private ("Enable Private Notes", Features
     * tab). When off, the per-note private flag is forced false so every note
     * is shared with all recruiters.
     */
    private function privateNotesEnabled(): bool
    {
        return (bool) Setting::getValue(
            'enable_private_notes',
            config('hr-manager.features.enable_private_notes', true)
        );
    }

    public function store(Request $request)
    {
        $request->validate([
            'noteable_type' => 'required|in:application,member',
            'noteable_id'   => 'required|integer',
            'content'       => 'required|string|max:5000',
            'is_private'    => 'nullable|boolean',
        ]);

        // Verify the user has access to the note's target (app's corp or member's corp)
        $this->assertCanAccessNoteable($request->noteable_type, (int) $request->noteable_id);

        $isPrivate = $this->privateNotesEnabled() && !empty($request->is_private);

        $note = Note::create([
            'noteable_type' => $request->noteable_type,
            'noteable_id'   => $request->noteable_id,
            'author_id'     => auth()->user()->id,
            'content'       => $request->content,
            'is_private'    => $isPrivate,
        ]);

        // Tell the application's handlers. Public application notes only: a
        // private note is a recruiter thinking aloud, and pinging a co-handler
        // about text they may not be permitted to read is worse than silence.
        $message = trans('hr-manager::notes.note_created');
        if (!$isPrivate && $request->noteable_type === 'application') {
            $ping = $this->pingHandlers($note);
            // Said out loud, so a note nobody was told about does not look like
            // a ping that went missing.
            if (in_array($ping['result'], ['sent', 'nobody', 'failed'], true)) {
                $message .= ' ' . trans('hr-manager::notes.auto_ping_' . $ping['result'], ['count' => $ping['pinged']]);
            }
        }

        return redirect()->back()->with('success', $message);
    }

    /**
     * Ping the application's handlers about a note that is already there: one
     * written while the automatic ping was off, or before anybody had joined.
     */
    public function ping(int $id)
    {
        $note = Note::findOrFail($id);
        if ($note->noteable_type !== 'application' || $note->is_private) {
            abort(404);
        }
        $this->assertCanAccessNoteable('application', (int) $note->noteable_id);

        $ping = $this->pingHandlers($note, (int) auth()->user()->id);

        return redirect()->back()->with(
            $ping['result'] === 'sent' ? 'success' : 'error',
            trans('hr-manager::notes.ping_' . $ping['result'], ['count' => $ping['pinged']])
        );
    }

    public function update(Request $request, int $id)
    {
        $note = Note::findOrFail($id);

        // Only author can edit their notes
        if ($note->author_id !== auth()->user()->id) {
            abort(403);
        }

        $request->validate([
            'content'    => 'required|string|max:5000',
            'is_private' => 'nullable|boolean',
        ]);

        $note->update([
            'content'    => $request->content,
            'is_private' => $this->privateNotesEnabled() && !empty($request->is_private),
        ]);

        return redirect()->back()->with('success', trans('hr-manager::notes.note_updated'));
    }

    public function destroy(int $id)
    {
        $note = Note::findOrFail($id);

        // Only author can delete their notes
        if ($note->author_id !== auth()->user()->id) {
            abort(403);
        }

        $note->delete();

        return redirect()->back()->with('success', trans('hr-manager::notes.note_deleted'));
    }

    /**
     * Verify user has corp access to the note target.
     */
    private function assertCanAccessNoteable(string $type, int $id): void
    {
        if ($type === 'application') {
            $application = Application::find($id);
            if (!$application) {
                abort(404, 'Application not found.');
            }
            $this->assertCanAccessCorp($application->corporation_id);
        } elseif ($type === 'member') {
            // For member notes, noteable_id is the EVE character_id
            $this->assertCanAccessCharacter($id);
        }
    }

    /**
     * Ping the application's handlers about a public note. A notification that
     * fails must never cost the operator the note they just wrote, so nothing
     * here throws.
     *
     * @param ?int $askedBy  who pressed the button, null when the note is new
     * @return array{result:string, pinged:int}
     */
    private function pingHandlers(Note $note, ?int $askedBy = null): array
    {
        try {
            $application = Application::find((int) $note->noteable_id);
            if (!$application) {
                return ['result' => 'failed', 'pinged' => 0];
            }

            return app(NotificationService::class)->notifyHandlerNote($application, $note, $askedBy);
        } catch (\Throwable $e) {
            Log::warning('[HR Manager] handler-note notification failed: ' . $e->getMessage());

            return ['result' => 'failed', 'pinged' => 0];
        }
    }
}
