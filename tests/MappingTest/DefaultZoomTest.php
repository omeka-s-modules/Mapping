<?php declare(strict_types=1);

namespace MappingTest;

use CommonTest\AbstractHttpControllerTestCase;
use Laminas\Router\Http\RouteMatch;

/**
 * The default zoom of the map of an item is a site setting with a fallback on
 * the general setting.
 */
class DefaultZoomTest extends AbstractHttpControllerTestCase
{
    protected array $createdIds = [];

    public function setUp(): void
    {
        parent::setUp();
        $this->loginAdmin();
    }

    public function tearDown(): void
    {
        $services = $this->getApplication()->getServiceManager();
        $services->get('Omeka\Settings')->delete('mapping_item_default_zoom');
        foreach (array_reverse($this->createdIds) as [$resourceName, $id]) {
            try {
                $services->get('Omeka\ApiManager')->delete($resourceName, $id);
            } catch (\Throwable $e) {
            }
        }
        parent::tearDown();
    }

    protected function loginAdmin(): void
    {
        $auth = $this->getApplication()->getServiceManager()->get('Omeka\AuthenticationService');
        $adapter = $auth->getAdapter();
        $adapter->setIdentity('admin@example.com');
        $adapter->setCredential('root');
        $auth->authenticate();
    }

    protected function api(): \Omeka\Api\Manager
    {
        return $this->getApplication()->getServiceManager()->get('Omeka\ApiManager');
    }

    protected function createItemWithPoint(array $data = []): int
    {
        $id = $this->api()->create('items', $data + [
            'o-module-mapping:feature' => [[
                'o-module-mapping:geography-type' => 'Point',
                'o-module-mapping:geography-coordinates' => [2.294497, 48.858252],
            ]],
        ])->getContent()->id();
        $this->createdIds[] = ['items', $id];
        return (int) $id;
    }

    protected function defaultZoom(string $html): ?string
    {
        return preg_match('~data-default-zoom="([^"]*)"~', $html, $matches) ? $matches[1] : null;
    }

    /**
     * Render the map of the item as in a resource page block of the site.
     */
    protected function renderSiteMap(int $itemId, $siteZoom): string
    {
        $services = $this->getApplication()->getServiceManager();
        $site = $this->api()->create('sites', [
            'o:title' => 'Zoom',
            'o:slug' => 'zoom-' . substr(md5(uniqid('', true)), 0, 8),
            'o:theme' => 'default',
            'o:is_public' => true,
        ])->getContent();
        $this->createdIds[] = ['sites', $site->id()];

        $services->get('Omeka\Settings\Site')->setTargetId($site->id());
        $services->get('Omeka\Settings\Site')->set('mapping_item_default_zoom', $siteZoom);

        $routeMatch = new RouteMatch(['__SITE__' => true, 'site-slug' => $site->slug()]);
        $routeMatch->setMatchedRouteName('site');
        $this->getApplication()->getMvcEvent()->setRouteMatch($routeMatch);

        $view = $services->get('ViewRenderer');
        $view->plugin('url')->setRouteMatch($routeMatch);
        $item = $this->api()->read('items', $itemId)->getContent();
        return (new \Mapping\Site\ResourcePageBlockLayout\Mapping())->render($view, $item);
    }

    public function testAdminMapUsesGeneralSetting(): void
    {
        $this->getApplication()->getServiceManager()->get('Omeka\Settings')->set('mapping_item_default_zoom', '12');
        $id = $this->createItemWithPoint();

        $this->dispatch('/admin/item/' . $id);
        $this->assertResponseStatusCode(200);
        $this->assertSame('12', $this->defaultZoom($this->getResponse()->getContent()));
    }

    public function testAdminMapWithoutSettingHasNoDefaultZoom(): void
    {
        $id = $this->createItemWithPoint();

        $this->dispatch('/admin/item/' . $id);
        $this->assertResponseStatusCode(200);
        $this->assertSame('', $this->defaultZoom($this->getResponse()->getContent()));
    }

    public function testSiteSettingOverridesGeneralSetting(): void
    {
        $this->getApplication()->getServiceManager()->get('Omeka\Settings')->set('mapping_item_default_zoom', '12');
        $this->assertSame('6', $this->defaultZoom($this->renderSiteMap($this->createItemWithPoint(), '6')));
    }

    public function testEmptySiteSettingFallsBackOnGeneralSetting(): void
    {
        $this->getApplication()->getServiceManager()->get('Omeka\Settings')->set('mapping_item_default_zoom', '12');
        $this->assertSame('12', $this->defaultZoom($this->renderSiteMap($this->createItemWithPoint(), '')));
    }

    public function testSiteZoomZeroIsNotAFallback(): void
    {
        $this->getApplication()->getServiceManager()->get('Omeka\Settings')->set('mapping_item_default_zoom', '12');
        $this->assertSame('0', $this->defaultZoom($this->renderSiteMap($this->createItemWithPoint(), '0')));
    }
}
