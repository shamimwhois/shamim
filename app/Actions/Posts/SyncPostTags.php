<?php

namespace App\Actions\Posts;

use App\Models\Post;
use App\Models\Tag;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class SyncPostTags
{
    /**
     * Replace the post's tag set.
     *
     * Integer entries are treated as existing tag IDs (positive integers only);
     * string entries are resolved by slug/name, preventing numeric tag names
     * like "2026" from being mistaken for foreign keys.
     *
     * @param  array<int, int|string>  $tags
     */
    public function handle(Post $post, array $tags): void
    {
        $intIds = [];
        $names = [];

        foreach ($tags as $tag) {
            if (is_int($tag) && $tag > 0) {
                $intIds[] = $tag;
            } elseif (is_string($tag)) {
                $trimmed = trim($tag);

                if ($trimmed !== '') {
                    $names[] = $trimmed;
                }
            }
        }

        $validIntIds = $intIds === []
            ? []
            : Tag::query()->whereIn('id', array_values(array_unique($intIds)))->pluck('id')
                ->map(fn (mixed $id): int => (int) $id)
                ->all();

        $resolvedIds = $names === [] ? [] : $this->resolveIds($names);

        $ids = array_values(array_unique([...$validIntIds, ...$resolvedIds]));

        $post->tags()->sync($ids);
        $post->unsetRelation('tags');
    }

    /**
     * Resolve a list of tag names into tag IDs, creating any that are new.
     *
     * @param  Collection<int, string>|array<int, string>  $names
     * @return array<int, int>
     */
    public function resolveIds(Collection|array $names): array
    {
        $slugToName = [];

        foreach ($names as $raw) {
            $name = Str::limit(trim($raw), 80, '');

            if ($name === '') {
                continue;
            }

            $slug = Str::slug($name);

            if ($slug === '') {
                continue;
            }

            $slugToName[$slug] ??= $name;
        }

        if ($slugToName === []) {
            return [];
        }

        $existing = Tag::query()
            ->whereIn('slug', array_keys($slugToName))
            ->pluck('id', 'slug')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();

        $ids = array_values($existing);

        foreach ($slugToName as $slug => $name) {
            if (isset($existing[$slug])) {
                continue;
            }

            $ids[] = $this->createOrFindTag($slug, $name);
        }

        return array_values(array_unique($ids));
    }

    /**
     * Resolve a list of tag names into existing tag IDs without creating new tags.
     *
     * @param  Collection<int, string>|array<int, string>  $names
     * @return Collection<int, int>
     */
    public function existingIds(Collection|array $names): Collection
    {
        $slugs = collect($names)
            ->map(fn (string $name): string => Str::slug(trim($name)))
            ->filter(fn (string $slug): bool => $slug !== '')
            ->unique()
            ->values();

        if ($slugs->isEmpty()) {
            return new Collection;
        }

        return Tag::query()
            ->whereIn('slug', $slugs)
            ->pluck('id')
            ->map(fn (mixed $id): int => (int) $id);
    }

    /**
     * Create a tag race-safely, falling back to lookup on concurrent unique collision.
     */
    protected function createOrFindTag(string $slug, string $name): int
    {
        try {
            $tag = Tag::query()->create([
                'name' => $name,
                'slug' => $slug,
            ]);

            return $tag->id;
        } catch (UniqueConstraintViolationException) {
            /** @var Tag $existing */
            $existing = Tag::query()
                ->where('slug', $slug)
                ->orWhereRaw('LOWER(name) = ?', [mb_strtolower($name, 'UTF-8')])
                ->firstOrFail();

            return $existing->id;
        }
    }
}
