<?php

namespace App\Http\Controllers;

use App\Models\Child;
use App\Models\HomeActionAssignment;
use App\Models\User;
use App\Services\HomeActionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** Home action steps for children, parents and teachers (URS FR-016), and the private evidence photo. */
class HomeActionController extends Controller
{
    public function __construct(private HomeActionService $actions) {}

    // ---- Child (kid session) ----

    private function kidOwns(Request $request, HomeActionAssignment $a): void
    {
        abort_unless((int) $request->session()->get('child_id') === $a->child_id, 404);
    }

    public function toggle(Request $request, HomeActionAssignment $assignment)
    {
        $this->kidOwns($request, $assignment);
        $data = $request->validate(['index' => 'required|integer|min:0|max:7', 'done' => 'required|boolean']);
        $this->actions->toggle($assignment, $data['index'], $data['done']);

        return back();
    }

    public function submit(Request $request, HomeActionAssignment $assignment)
    {
        $this->kidOwns($request, $assignment);
        $data = $request->validate(['note' => 'nullable|string|max:500', 'photo' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:8192']);
        $this->actions->submit($assignment, $data['note'] ?? null, $request->file('photo'));

        return back()->with('success', 'Sent to your parent! 📨');
    }

    // ---- Parent ----

    private function parentOwns(Request $request, HomeActionAssignment $a): void
    {
        abort_unless($a->child && $a->child->parent_id === $request->user()->id, 404);
    }

    public function verify(Request $request, HomeActionAssignment $assignment)
    {
        $this->parentOwns($request, $assignment);
        $this->actions->parentVerify($assignment, $request->user());
        $fresh = $assignment->fresh();

        return back()->with('success', $fresh->status === 'completed'
            ? "Confirmed! {$assignment->child->name} earned {$fresh->points_awarded} BP. 🎉"
            : 'Confirmed. The teacher will review it next.');
    }

    public function parentReturn(Request $request, HomeActionAssignment $assignment)
    {
        $this->parentOwns($request, $assignment);
        $this->actions->sendBack($assignment, 'parent', $request->validate(['comment' => 'required|string|max:250'])['comment']);

        return back()->with('success', 'Sent back with your note.');
    }

    // ---- Teacher / HQ ----

    public function approve(Request $request, HomeActionAssignment $assignment)
    {
        abort_unless($this->actions->canReview($request->user(), $assignment), 403);
        $this->actions->teacherApprove($assignment, $request->user(), $request->validate(['comment' => 'nullable|string|max:250'])['comment'] ?? null);

        return back()->with('success', 'Reviewed and completed. Points paid. ✅');
    }

    public function teacherReturn(Request $request, HomeActionAssignment $assignment)
    {
        abort_unless($this->actions->canReview($request->user(), $assignment), 403);
        $this->actions->sendBack($assignment, 'teacher', $request->validate(['comment' => 'required|string|max:250'])['comment']);

        return back()->with('success', 'Sent back to the child with your comment.');
    }

    // ---- Evidence photo (private) ----

    public function evidence(Request $request, HomeActionAssignment $assignment)
    {
        $user = $request->user();
        $child = $assignment->child()->with('cohort')->first();
        $ok = match ($user->role) {
            User::ADMIN => true,
            User::PARENT => $child?->parent_id === $user->id,
            User::LICENSEE => $child && $user->canManageCentre($child->centre_id),
            default => $this->actions->canReview($user, $assignment),
        };
        abort_unless($ok && $assignment->evidence_path && Storage::disk(HomeActionService::DISK)->exists($assignment->evidence_path), 404);

        return Storage::disk(HomeActionService::DISK)->response($assignment->evidence_path, null, [
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
