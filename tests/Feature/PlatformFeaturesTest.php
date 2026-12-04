<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\ReadingSeries;
use App\Models\SeriesEntry;
use App\Models\User;
use App\Models\UserFollow;
use App\Models\Work;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PlatformFeaturesTest extends TestCase
{
    use RefreshDatabase;

    protected function makeUser(string $name, string $username, string $role = 'MEMBER'): User
    {
        return User::create([
            'name' => $name,
            'username' => $username,
            'email' => $username . '@example.com',
            'password' => bcrypt('password'),
            'role' => $role,
            'dm_policy' => 'MUTUAL',
        ]);
    }

    public function test_dm_privacy_enforces_mutual_follow_by_default(): void
    {
        $alice = $this->makeUser('Alice', 'alice');
        $bob = $this->makeUser('Bob', 'bob');

        // Without mutual follow -> 403
        $this->withHeaders(['X-User-Id' => $alice->id])
            ->postJson('/api/chat/messages', [
                'recipient_id' => $bob->id,
                'body' => 'Olá Bob!',
            ])
            ->assertStatus(403);

        // One-way follow -> still 403 for MUTUAL
        UserFollow::create(['follower_id' => $alice->id, 'following_id' => $bob->id]);
        $this->withHeaders(['X-User-Id' => $alice->id])
            ->postJson('/api/chat/messages', [
                'recipient_id' => $bob->id,
                'body' => 'Olá Bob!',
            ])
            ->assertStatus(403);

        // Mutual follow -> 201
        UserFollow::create(['follower_id' => $bob->id, 'following_id' => $alice->id]);
        $this->withHeaders(['X-User-Id' => $alice->id])
            ->postJson('/api/chat/messages', [
                'recipient_id' => $bob->id,
                'body' => 'Agora sim!',
            ])
            ->assertStatus(201);
    }

    public function test_bookmarks_and_margin_notes_are_scoped_to_user(): void
    {
        $alice = $this->makeUser('Alice', 'alice');
        $bob = $this->makeUser('Bob', 'bob');
        $cat = Category::create([
            'name' => 'Teologia',
            'slug' => 'teologia',
            'latin_motto' => 'Soli Deo Gloria',
            'description' => 'Estudos teológicos.',
            'icon_name' => 'BookOpen',
        ]);
        $work = Work::create([
            'title' => 'Institutas',
            'slug' => 'institutas',
            'creator' => 'João Calvino',
            'media_type' => 'BOOK',
            'release_year' => 1536,
            'category_id' => $cat->id,
            'synopsis' => 'Resumo da obra.',
            'affiliate_url' => '',
            'status' => 'APPROVED',
            'submitted_by_id' => $alice->id,
        ]);

        // Toggle bookmark on and off
        $this->withHeaders(['X-User-Id' => $alice->id])
            ->postJson('/api/bookmarks/toggle', [
                'target_type' => 'WORK',
                'target_id' => $work->id,
            ])
            ->assertStatus(200)
            ->assertJson(['bookmarked' => true]);

        // Create margin note as Alice
        $noteRes = $this->withHeaders(['X-User-Id' => $alice->id])
            ->postJson('/api/margin-notes', [
                'target_type' => 'WORK',
                'target_id' => $work->id,
                'quote_excerpt' => 'Conhecimento de Deus e de nós mesmos',
                'note_body' => 'Ponto central do Livro I.',
            ])
            ->assertStatus(201);

        $noteId = $noteRes->json('note.id');

        // Bob cannot delete Alice's private margin note
        $this->withHeaders(['X-User-Id' => $bob->id])
            ->deleteJson("/api/margin-notes/{$noteId}")
            ->assertStatus(404);

        // Alice can delete her own margin note
        $this->withHeaders(['X-User-Id' => $alice->id])
            ->deleteJson("/api/margin-notes/{$noteId}")
            ->assertStatus(200)
            ->assertJson(['deleted' => true]);
    }

    public function test_series_entry_read_progress_and_media_upload(): void
    {
        Storage::fake('public');

        $author = $this->makeUser('Autor', 'autor', 'COLUMNIST');
        $cat = Category::create([
            'name' => 'Clássicos',
            'slug' => 'classicos',
            'latin_motto' => 'Tolle Lege',
            'description' => 'Clássicos cristãos.',
            'icon_name' => 'BookOpen',
        ]);
        $series = ReadingSeries::create([
            'title' => 'Confissões',
            'slug' => 'confissoes',
            'description' => 'Leitura comentada.',
            'category_id' => $cat->id,
            'author_id' => $author->id,
            'status' => 'ACTIVE',
        ]);
        $entry = SeriesEntry::create([
            'series_id' => $series->id,
            'author_id' => $author->id,
            'entry_number' => 1,
            'title' => 'Livro I',
            'slug' => 'livro-i',
            'body' => 'Texto da primeira nota.',
        ]);

        // Toggle read progress
        $this->withHeaders(['X-User-Id' => $author->id])
            ->postJson("/api/series/{$series->id}/entries/{$entry->id}/toggle-read")
            ->assertStatus(200)
            ->assertJson(['is_read' => true, 'series_entry_id' => $entry->id]);

        // Upload base64 1x1 PNG via /api/media/upload
        $tinyPng = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=';
        $uploadRes = $this->withHeaders(['X-User-Id' => $author->id])
            ->postJson('/api/media/upload', ['data_url' => $tinyPng])
            ->assertStatus(201);

        $url = $uploadRes->json('url');
        $this->assertStringStartsWith('/api/media/', $url);
        Storage::disk('public')->assertExists('media/' . basename($url));
    }

    public function test_mention_in_comment_creates_notification(): void
    {
        $alice = $this->makeUser('Alice', 'alice');
        $bob = $this->makeUser('Bob', 'bob');
        $cat = Category::create([
            'name' => 'Debates',
            'slug' => 'debates',
            'latin_motto' => 'Veritas',
            'description' => 'Debates abertos.',
            'icon_name' => 'MessageSquareQuote',
        ]);
        $work = Work::create([
            'title' => 'Obras de Agostinho',
            'slug' => 'obras-de-agostinho',
            'creator' => 'Agostinho',
            'media_type' => 'BOOK',
            'release_year' => 400,
            'category_id' => $cat->id,
            'synopsis' => 'Resumo.',
            'affiliate_url' => '',
            'status' => 'APPROVED',
            'submitted_by_id' => $alice->id,
        ]);

        $this->withHeaders(['X-User-Id' => $alice->id])
            ->postJson('/api/comments', [
                'body' => 'Excelente ponto, @bob! O que acha?',
                'work_id' => $work->id,
            ])
            ->assertStatus(201);

        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $bob->id,
            'type' => 'MENTION',
        ]);
    }
}
