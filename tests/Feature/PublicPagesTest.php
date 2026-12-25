<?php

namespace Tests\Feature;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/** The start pages and the documentation, which nobody has to sign in for. */
class PublicPagesTest extends TestCase
{
    public function test_every_page_opens_and_its_links_lead_somewhere(): void
    {
        $pages = array_map($this->open(...), $this->publicPages());
        $dead = [];

        foreach ($pages as $path => $page) {
            foreach ($this->links($page) as $link) {
                if (! $this->leadsSomewhere($link, $path, $pages)) {
                    $dead[] = "{$path} links to {$link}";
                }
            }
        }

        $this->assertGreaterThan(20, count($pages));
        $this->assertSame([], $dead);
    }

    /** @return array<string, string> */
    private function publicPages(): array
    {
        $paths = collect(Route::getRoutes()->getRoutesByMethod()['GET'])
            ->map(fn ($route) => '/' . ltrim($route->uri(), '/'))
            ->filter(fn (string $path) => $path === '/' || $path === '/welcome' || str_starts_with($path, '/docs'))
            ->reject(fn (string $path) => str_contains($path, '{'))
            ->values()->all();

        return array_combine($paths, $paths);
    }

    private function open(string $path): DOMXPath
    {
        $response = $this->get($path);
        $this->assertSame(200, $response->getStatusCode(), "{$path}: " . $response->exception?->getMessage());

        $document = new DOMDocument();
        @$document->loadHTML($response->getContent());

        return new DOMXPath($document);
    }

    /** @return list<string> links within this site */
    private function links(DOMXPath $page): array
    {
        return collect($page->query('//a[@href]'))
            ->map(fn (DOMElement $link) => str_replace(url('/'), '', $link->getAttribute('href')))
            ->map(fn (string $href) => $href === '' ? '/' : $href)
            ->filter(fn (string $href) => str_starts_with($href, '/') || str_starts_with($href, '#'))
            ->unique()->values()->all();
    }

    /** @param array<string, DOMXPath> $pages */
    private function leadsSomewhere(string $link, string $from, array $pages): bool
    {
        [$path, $anchor] = explode('#', $link, 2) + [1 => ''];
        $path = $path === '' ? $from : $path;

        // Packed by scripts/build-sdk-downloads.sh from the folder of the same name.
        if (preg_match('~^/downloads/([\w-]+)\.zip$~', $path, $download)) {
            return is_dir(base_path("packages/{$download[1]}"));
        }

        if ($anchor !== '' && isset($pages[$path])) {
            return $pages[$path]->query("//*[@id='{$anchor}']")->length === 1;
        }

        try {
            return Route::getRoutes()->match(Request::create($path))->getName() !== 'docs.section'
                || $this->get($path)->isOk();
        } catch (HttpException) {
            return false;
        }
    }
}
