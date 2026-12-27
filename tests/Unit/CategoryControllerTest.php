<?php

namespace Tests\Unit;

use App\Modules\Categories\Controllers\CategoryController;
use App\Modules\Products\Interfaces\ProductServiceInterface;
use App\Modules\Users\Interfaces\UserServiceInterface;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class CategoryControllerTest extends TestCase
{
    public function test_it_returns_not_modified_when_the_client_sends_the_same_etag(): void
    {
        $categories = new LengthAwarePaginator([], 0, 10, 1);
        Cache::shouldReceive('remember')
            ->twice()
            ->andReturn($categories);

        $controller = new CategoryController(
            $this->createMock(UserServiceInterface::class),
            $this->createMock(ProductServiceInterface::class),
        );

        $firstResponse = $controller->index(Request::create('/api/v1/categories', 'GET'));
        $etag = $firstResponse->headers->get('ETag');

        $this->assertNotEmpty($etag);
        $cacheControl = $firstResponse->headers->get('Cache-Control');
        $this->assertStringContainsString('private', $cacheControl);
        $this->assertStringContainsString('no-cache', $cacheControl);

        $secondRequest = Request::create('/api/v1/categories', 'GET', [], [], [], [
            'HTTP_IF_NONE_MATCH' => $etag,
        ]);
        $secondResponse = $controller->index($secondRequest);

        $this->assertSame(304, $secondResponse->getStatusCode());
        $this->assertSame('', $secondResponse->getContent());
        $this->assertSame($etag, $secondResponse->headers->get('ETag'));
    }
}
