<?php

use App\Enums\EmailStatus;
use App\Enums\EmailType;
use App\Enums\NewsStatus;
use App\Jobs\DeliverEmail;
use App\Mail\NewsAnnouncementMail;
use App\Models\AuditLog;
use App\Models\EmailLog;
use App\Models\News;
use App\Models\User;
use App\Services\Mail\EmailDelivery;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    $this->withHeaders(['Referer' => 'http://localhost']);
    $this->manager = User::factory()->manager()->create();
    $this->competitor = User::factory()->create();
});

function newsCount(string $type = 'NEWS_PUBLISHED'): int
{
    return DB::table('notifications')->where('type', $type)->count();
}

it('lets sports management create, edit and list news', function () {
    $id = $this->actingAs($this->manager)->postJson('/api/v1/news', ['title' => 'Fermeture', 'content' => "Ligne 1\nLigne 2"])
        ->assertCreated()->assertJsonPath('data.status', 'DRAFT')->assertJsonPath('data.published_at', null)
        ->assertJsonPath('data.can_publish', true)->json('data.id');

    $this->actingAs($this->manager)->patchJson("/api/v1/news/{$id}", ['title' => 'Fermeture exceptionnelle'])
        ->assertOk()->assertJsonPath('data.title', 'Fermeture exceptionnelle')->assertJsonPath('data.content', "Ligne 1\nLigne 2");

    $this->actingAs($this->manager)->getJson('/api/v1/news')->assertOk()->assertJsonCount(1, 'data');
    expect(AuditLog::whereIn('action', ['NEWS_CREATED', 'NEWS_UPDATED'])->count())->toBe(2)
        ->and(News::first()->created_by)->toBe($this->manager->id);
});

it('validates input and forbids competitors from managing news', function () {
    $this->actingAs($this->manager)->postJson('/api/v1/news', ['title' => '', 'content' => ''])->assertUnprocessable()->assertJsonValidationErrors(['title', 'content']);
    $this->actingAs($this->manager)->postJson('/api/v1/news', ['title' => str_repeat('a', 201), 'content' => 'x'])->assertUnprocessable()->assertJsonValidationErrors(['title']);

    $news = News::factory()->published()->create();
    $this->actingAs($this->competitor)->postJson('/api/v1/news', ['title' => 't', 'content' => 'c'])->assertForbidden();
    $this->actingAs($this->competitor)->patchJson("/api/v1/news/{$news->uuid}", ['title' => 't'])->assertForbidden();
    foreach (['publish', 'unpublish', 'archive', 'republish'] as $action) {
        $this->actingAs($this->competitor)->postJson("/api/v1/news/{$news->uuid}/{$action}")->assertForbidden();
    }
    $this->actingAs($this->competitor)->deleteJson("/api/v1/news/{$news->uuid}")->assertForbidden();
});

it('requires authentication', function () {
    $this->getJson('/api/v1/news')->assertUnauthorized();
});

it('shows competitors only published news and 404s the others', function () {
    $published = News::factory()->published()->create();
    $draft = News::factory()->create();
    $archived = News::factory()->archived()->create();

    $this->actingAs($this->competitor)->getJson('/api/v1/news')->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $published->uuid)->assertJsonMissingPath('data.0.created_by')->assertJsonMissingPath('data.0.can_delete');
    $this->actingAs($this->competitor)->getJson('/api/v1/news?status=DRAFT')->assertOk()->assertJsonCount(1, 'data');
    $this->actingAs($this->competitor)->getJson("/api/v1/news/{$published->uuid}")->assertOk();
    $this->actingAs($this->competitor)->getJson("/api/v1/news/{$draft->uuid}")->assertNotFound();
    $this->actingAs($this->competitor)->getJson("/api/v1/news/{$archived->uuid}")->assertNotFound();

    $this->actingAs($this->manager)->getJson('/api/v1/news')->assertJsonCount(3, 'data');
    $this->actingAs($this->manager)->getJson('/api/v1/news?status=ARCHIVED')->assertJsonCount(1, 'data');
    $this->actingAs($this->manager)->getJson("/api/v1/news/{$draft->uuid}")->assertOk();
});

it('announces on first publication only, to active accounts, one email each', function () {
    Queue::fake();
    $active = User::factory()->count(2)->create();
    User::factory()->invited()->create();
    User::factory()->disabled()->create();
    $news = News::factory()->create(['created_by' => $this->manager->id]);

    $this->actingAs($this->manager)->postJson("/api/v1/news/{$news->uuid}/publish")
        ->assertOk()->assertJsonPath('data.status', 'PUBLISHED');

    // gestionnaire + compétiteur + 2 comptes actifs ; ni invité ni désactivé
    expect(newsCount())->toBe(4)
        ->and(EmailLog::where('type', EmailType::NewsAnnouncement)->count())->toBe(4)
        ->and(EmailLog::where('type', EmailType::NewsAnnouncement)->pluck('recipient')->unique())->toHaveCount(4)
        ->and(EmailLog::where('type', EmailType::NewsAnnouncement)->where('news_id', $news->id)->count())->toBe(4)
        ->and($news->refresh()->published_at)->not->toBeNull()->and($news->announced_at)->not->toBeNull();
    Queue::assertPushed(DeliverEmail::class, 4);
    expect(json_decode(DB::table('notifications')->where('notifiable_id', $active[0]->id)->first()->data, true)['link'])->toBe('/actualites/'.$news->uuid);
});

it('never re-announces on correction, unpublish, archive or republish', function () {
    Queue::fake();
    $news = News::factory()->create();
    $this->actingAs($this->manager)->postJson("/api/v1/news/{$news->uuid}/publish")->assertOk();
    $firstPublishedAt = $news->refresh()->published_at;
    $notifications = newsCount();
    $emails = EmailLog::count();

    $this->actingAs($this->manager)->patchJson("/api/v1/news/{$news->uuid}", ['content' => 'corrigé'])->assertOk();
    $this->actingAs($this->manager)->postJson("/api/v1/news/{$news->uuid}/unpublish")->assertOk()->assertJsonPath('data.status', 'DRAFT');
    $this->actingAs($this->competitor)->getJson("/api/v1/news/{$news->uuid}")->assertNotFound();
    $this->actingAs($this->manager)->postJson("/api/v1/news/{$news->uuid}/publish")->assertOk()->assertJsonPath('data.status', 'PUBLISHED');
    $this->actingAs($this->manager)->postJson("/api/v1/news/{$news->uuid}/archive")->assertOk()->assertJsonPath('data.status', 'ARCHIVED');
    $this->actingAs($this->manager)->postJson("/api/v1/news/{$news->uuid}/republish")->assertOk()->assertJsonPath('data.status', 'PUBLISHED');

    expect(newsCount())->toBe($notifications)->and(EmailLog::count())->toBe($emails)
        ->and($news->refresh()->published_at->equalTo($firstPublishedAt))->toBeTrue();
    expect(AuditLog::whereIn('action', ['NEWS_PUBLISHED', 'NEWS_UNPUBLISHED', 'NEWS_ARCHIVED', 'NEWS_REPUBLISHED', 'NEWS_UPDATED'])->count())->toBe(6);
});

it('enforces the state machine with stable codes', function () {
    $draft = News::factory()->create();
    $published = News::factory()->published()->create();
    $archived = News::factory()->archived()->create();
    $call = fn (News $n, string $a) => $this->actingAs($this->manager)->postJson("/api/v1/news/{$n->uuid}/{$a}");

    foreach ([[$draft, 'unpublish'], [$draft, 'archive'], [$draft, 'republish'], [$published, 'publish'], [$published, 'republish'],
        [$archived, 'publish'], [$archived, 'unpublish'], [$archived, 'archive']] as [$news, $action]) {
        $call($news, $action)->assertUnprocessable()->assertJsonPath('code', 'NEWS_TRANSITION_NOT_ALLOWED');
    }
});

it('deletes only never-published drafts', function () {
    $draft = News::factory()->create();
    $unpublished = News::factory()->published()->create(['status' => NewsStatus::Draft]);
    $published = News::factory()->published()->create();

    $this->actingAs($this->manager)->deleteJson("/api/v1/news/{$unpublished->uuid}")->assertUnprocessable()->assertJsonPath('code', 'NEWS_DELETE_NOT_ALLOWED');
    $this->actingAs($this->manager)->deleteJson("/api/v1/news/{$published->uuid}")->assertUnprocessable()->assertJsonPath('code', 'NEWS_DELETE_NOT_ALLOWED');
    $this->actingAs($this->manager)->getJson("/api/v1/news/{$draft->uuid}")->assertJsonPath('data.can_delete', true);
    $this->actingAs($this->manager)->deleteJson("/api/v1/news/{$draft->uuid}")->assertNoContent();

    expect(News::count())->toBe(2)->and(AuditLog::where('action', 'NEWS_DELETED')->count())->toBe(1);
});

it('delivers the announcement email and abandons it for an inactive recipient', function () {
    $news = News::factory()->create();
    $this->actingAs($this->manager)->postJson("/api/v1/news/{$news->uuid}/publish")->assertOk();
    $log = EmailLog::where('recipient', $this->competitor->email)->firstOrFail();

    expect($log->status)->toBe(EmailStatus::Sent);
    Mail::fake();
    $other = EmailLog::where('recipient', $this->manager->email)->firstOrFail();
    $other->update(['status' => EmailStatus::Pending]);
    $this->manager->update(['status' => 'DISABLED']);
    app(EmailDelivery::class)->attempt($other->id, ['news_id' => $news->id, 'user_id' => $this->manager->id], true);
    Mail::assertNothingSent();
    expect($other->refresh()->status)->toBe(EmailStatus::Failed);
});

it('does not undo a publication when emails fail', function () {
    Queue::shouldReceive('push')->andThrow(new RuntimeException('queue down'));
    $news = News::factory()->create();

    $this->actingAs($this->manager)->postJson("/api/v1/news/{$news->uuid}/publish")->assertOk();

    expect($news->refresh()->status)->toBe(NewsStatus::Published)
        ->and(EmailLog::where('type', EmailType::NewsAnnouncement)->where('status', EmailStatus::Failed)->count())->toBeGreaterThan(0);
});

it('sends the mailable with title and link only', function () {
    Mail::fake();
    $news = News::factory()->create(['title' => 'Tournoi', 'content' => 'SECRET-CONTENT']);
    $this->actingAs($this->manager)->postJson("/api/v1/news/{$news->uuid}/publish")->assertOk();

    Mail::assertSent(NewsAnnouncementMail::class, fn ($m) => $m->hasTo($this->competitor->email)
        && str_contains($m->render(), 'Tournoi') && str_contains($m->render(), '/actualites/'.$news->uuid)
        && ! str_contains($m->render(), 'SECRET-CONTENT'));
});

it('retries a failed announcement email only while the news is public', function () {
    Queue::fake();
    $news = News::factory()->create();
    $this->actingAs($this->manager)->postJson("/api/v1/news/{$news->uuid}/publish")->assertOk();
    $log = EmailLog::where('recipient', $this->competitor->email)->firstOrFail();
    $log->update(['status' => EmailStatus::Failed, 'attempt_count' => 1]);

    $this->actingAs($this->manager)->postJson("/api/v1/email-logs/{$log->uuid}/retry")->assertOk();

    $log->refresh()->update(['status' => EmailStatus::Failed]);
    $this->actingAs($this->manager)->postJson("/api/v1/news/{$news->uuid}/unpublish")->assertOk();
    $this->actingAs($this->manager)->postJson("/api/v1/email-logs/{$log->uuid}/retry")
        ->assertUnprocessable()->assertJsonPath('code', 'EMAIL_RETRY_UNAVAILABLE');
});
