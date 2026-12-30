<?php

namespace HrManager\Http\Controllers;

use Carbon\Carbon;
use HrManager\Http\Controllers\Traits\ScopesCorporationAccess;
use HrManager\Http\Controllers\Traits\SharesMenuEntry;
use HrManager\Models\BoardPost;
use HrManager\Services\AuditService;
use HrManager\Services\BoardService;
use HrManager\Services\BoardSquadService;
use HrManager\Services\NameResolutionService;
use HrManager\Services\NotificationService;
use HrManager\Support\MemberText;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * The info board, from the side of whoever writes on it. Members read it on My
 * Corp, in MyCorpController.
 */
class BoardController extends Controller
{
    use ScopesCorporationAccess;
    use SharesMenuEntry;

    /** Who reads what is written here. */
    protected const AUDIENCE = BoardService::MEMBERS;

    /** What its routes and its words are called. */
    protected const PAGE = 'board';

    public function __construct()
    {
        $this->middleware(function (Request $request, \Closure $next) {
            abort_unless(BoardService::mayWrite($request->user(), static::AUDIENCE), 403);
            abort_unless(app(BoardService::class)->available(), 503, 'The info board tables are missing: restart SeAT to run the pending migration.');

            return $next($request);
        });
    }

    public function index(Request $request, NotificationService $notifications, NameResolutionService $resolver)
    {
        $corporations = $this->managedCorporations();
        $corporationId = $this->pickedCorporation($request, $corporations);
        if ($corporationId === null) {
            return view('hr-manager::board.index', ['page' => static::PAGE, 'corporations' => [], 'corporationId' => null, 'pageTabs' => $this->tabs()]);
        }

        // In the order members have them, and the ones they no longer see last.
        $posts = BoardPost::where('audience', static::AUDIENCE)->where('corporation_id', $corporationId)
            ->orderByRaw('case when shows_until is not null and shows_until < ? then 1 else 0 end', [Carbon::today()->toDateString()])
            ->orderByDesc('pinned')->orderByDesc('id')->paginate(BoardService::PER_PAGE);

        return view('hr-manager::board.index', [
            'page'          => static::PAGE,
            'corporations'  => $corporations,
            'corporationId' => $corporationId,
            'posts'         => $posts,
            'names'         => $resolver->getCharacterNames(self::writers($posts->items())),
            'discordHears'  => $notifications->boardPostsHeard($corporationId, static::AUDIENCE),
            'squadBadges'   => app(BoardSquadService::class)->badgesForWriter($posts->items()),
            'pageTabs'      => $this->tabs($corporationId),
        ] + $this->squads($corporations[$corporationId]));
    }

    public function store(Request $request, BoardService $board, NotificationService $notifications, NameResolutionService $resolver)
    {
        $corporationId = (int) $request->input('corporation_id');
        abort_unless(isset($this->managedCorporations()[$corporationId]), 403, 'You cannot write for that corporation.');

        $post = null;
        $problem = $board->post((int) auth()->id(), $corporationId, $request->all(), $post, static::AUDIENCE);
        if ($problem === 'already_there') {
            return $this->toList($corporationId)->with('success', self::says('already_there'));
        }
        if ($problem !== null) {
            return $this->toList($corporationId)->withInput()->with('error', self::says($problem));
        }

        $said = $post->squads_only ? 'posted_squads' : 'posted';
        if (!$post->squads_only && $request->boolean('discord') && $notifications->boardPostsHeard($corporationId, static::AUDIENCE)) {
            $writer = $resolver->getCharacterNames(self::writers([$post]))[$post->created_by_character_id] ?? null;
            $said = $notifications->notifyBoardPost($post, $writer) ? 'posted_told' : 'posted_not_told';
        }

        return $this->toList($corporationId)->with($said === 'posted_not_told' ? 'warning' : 'success', self::says($said));
    }

    /** What a text will look like, for the editor here and for the message from HR. */
    public function preview(Request $request)
    {
        $text = $request->input('text');
        abort_unless(is_string($text) && mb_strlen($text) <= BoardService::MAX_TEXT, 422);

        return response()->json(['html' => MemberText::html($text)]);
    }

    public function edit(int $id)
    {
        $post = $this->wanted($id);
        $name = $this->managedCorporations()[$post->corporation_id] ?? ('#' . $post->corporation_id);

        return view('hr-manager::board.edit', [
            'page'            => static::PAGE,
            'post'            => $post,
            'corporationId'   => $post->corporation_id,
            'corporationName' => $name,
        ] + $this->squads($name, $post));
    }

    public function update(Request $request, int $id, BoardService $board)
    {
        $post = $this->wanted($id);
        $problem = $board->change($post, (int) auth()->id(), $request->all());

        if ($problem === null) {
            $said = $post->isOver() ? 'saved_over' : ($post->squads_only ? 'saved_squads' : 'saved');

            return $this->toList($post->corporation_id)->with('success', self::says($said));
        }
        $typed = $request->all();
        if ($problem === 'squads_changed') {
            $typed['squads'] = app(BoardSquadService::class)->of([$post->id])[$post->id] ?? [];
        }

        return redirect()->route('hr-manager.' . static::PAGE . '.edit', $post->id)->withInput($typed)->with('error', self::says($problem));
    }

    public function destroy(int $id)
    {
        $post = $this->wanted($id);
        app(BoardService::class)->delete($post);

        app(AuditService::class)->action(static::PAGE . '.destroy', AuditService::CAT_DECISION, [
            'target_type'    => static::PAGE,
            'target_id'      => $post->id,
            'target_label'   => $post->title,
            'corporation_id' => $post->corporation_id,
            'summary'        => 'Deleted the ' . (static::AUDIENCE === BoardService::MEMBERS ? 'info' : 'recruiter') . ' board post "' . $post->title . '"',
        ]);

        return $this->toList($post->corporation_id)->with('success', self::says('deleted'));
    }

    /** What the form needs to offer squads. Recruiters' posts have none. */
    private function squads(string $corporationName, ?BoardPost $post = null): array
    {
        if (static::AUDIENCE !== BoardService::MEMBERS) {
            return ['squadChoices' => [], 'squadsNow' => [], 'squadCorp' => $corporationName];
        }
        $squads = app(BoardSquadService::class);
        $now = $post === null ? [] : ($squads->of([$post->id])[$post->id] ?? []);

        return ['squadChoices' => $squads->choices($now), 'squadsNow' => $now, 'squadCorp' => $corporationName];
    }

    private function wanted(int $id): BoardPost
    {
        $post = BoardPost::where('audience', static::AUDIENCE)->findOrFail($id);
        $this->assertCanAccessCorp($post->corporation_id);

        return $post;
    }

    protected function tabs(?int $corporationId = null): array
    {
        return $this->contentTabs('board', $corporationId);
    }

    private function toList(int $corporationId)
    {
        return redirect()->route('hr-manager.' . static::PAGE . '.index', ['corporation_id' => $corporationId]);
    }

    private static function says(string $what): string
    {
        return trans('hr-manager::' . static::PAGE . '.' . $what, [
            'n' => number_format($what === 'title_too_long' ? BoardService::MAX_TITLE : BoardService::MAX_TEXT),
        ]);
    }

    /** @return int[] */
    private static function writers(array $posts): array
    {
        $ids = [];
        foreach ($posts as $post) {
            array_push($ids, $post->created_by_character_id, $post->edited_by_character_id);
        }

        return array_values(array_unique(array_filter($ids)));
    }
}
