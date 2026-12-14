<?php declare(strict_types=1);

namespace MappingTest;

use CommonTest\AbstractTestCase;

/**
 * Cover the explicit deletion of mapping features through the item payload.
 *
 * Features are removed only when the payload flags them with "o:delete".
 * Features absent from the payload are preserved, so a feature orphaned by a
 * media→digital object conversion is not silently dropped.
 */
class FeatureDeletionTest extends AbstractTestCase
{
    protected array $createdIds = [];

    public function setUp(): void
    {
        parent::setUp();
        $this->loginAdmin();
    }

    public function tearDown(): void
    {
        if ($this->createdIds) {
            $api = $this->api();
            foreach (array_reverse($this->createdIds) as $entry) {
                [$type, $id] = $entry;
                try {
                    $api->delete($type, $id);
                } catch (\Throwable $e) {
                }
            }
            $this->createdIds = [];
        }
        parent::tearDown();
    }

    protected function loginAdmin(): void
    {
        $auth = $this->getService('Omeka\AuthenticationService');
        if ($auth->hasIdentity()) {
            return;
        }
        $adapter = $auth->getAdapter();
        $adapter->setIdentity('admin@example.com');
        $adapter->setCredential('root');
        $auth->authenticate();
    }

    protected function api(): \Omeka\Api\Manager
    {
        return $this->getService('Omeka\ApiManager');
    }

    protected function track(string $type, int $id): void
    {
        $this->createdIds[] = [$type, $id];
    }

    /**
     * Create an item with the given number of point features.
     *
     * @return array The item representation and the ordered feature ids.
     */
    protected function createItemWithFeatures(int $total): array
    {
        $features = [];
        for ($i = 0; $i < $total; $i++) {
            $features[] = [
                'o-module-mapping:geography-type' => 'Point',
                'o-module-mapping:geography-coordinates' => [$i, $i],
            ];
        }

        $item = $this->api()->create('items', [
            'o-module-mapping:feature' => $features,
        ])->getContent();
        $this->track('items', $item->id());

        $ids = $this->featureIds($item->id());
        self::assertCount($total, $ids, 'Setup must create the features.');

        return [$item, $ids];
    }

    /**
     * @return int[]
     */
    protected function featureIds(int $itemId): array
    {
        $features = $this->api()
            ->search('mapping_features', ['item_id' => $itemId])
            ->getContent();
        return array_map(fn ($feature) => $feature->id(), $features);
    }

    public function testFlaggedFeatureIsDeletedAndOthersAreKept(): void
    {
        [$item, $ids] = $this->createItemWithFeatures(2);
        [$toDelete, $toKeep] = $ids;

        $this->api()->update('items', $item->id(), [
            'o-module-mapping:feature' => [
                ['o:id' => $toDelete, 'o:delete' => '1'],
                [
                    'o:id' => $toKeep,
                    'o-module-mapping:geography-type' => 'Point',
                    'o-module-mapping:geography-coordinates' => [1, 1],
                ],
            ],
        ]);

        self::assertSame([$toKeep], $this->featureIds($item->id()));
    }

    public function testLastFeatureIsDeletedWhenFlagged(): void
    {
        [$item, $ids] = $this->createItemWithFeatures(1);

        $this->api()->update('items', $item->id(), [
            'o-module-mapping:feature' => [
                ['o:id' => $ids[0], 'o:delete' => '1'],
            ],
        ]);

        self::assertSame([], $this->featureIds($item->id()));
    }

    public function testFeatureAbsentFromPayloadIsPreserved(): void
    {
        [$item, $ids] = $this->createItemWithFeatures(2);

        // No feature key at all: nothing is removed.
        $this->api()->update('items', $item->id(), []);
        self::assertSame($ids, $this->featureIds($item->id()));

        // Only one feature submitted: the other one is still preserved.
        $this->api()->update('items', $item->id(), [
            'o-module-mapping:feature' => [
                [
                    'o:id' => $ids[0],
                    'o-module-mapping:geography-type' => 'Point',
                    'o-module-mapping:geography-coordinates' => [5, 5],
                ],
            ],
        ]);
        self::assertSame($ids, $this->featureIds($item->id()));
    }

    public function testFeatureOfAnotherItemIsNotDeleted(): void
    {
        [$itemA, $idsA] = $this->createItemWithFeatures(1);
        [$itemB, $idsB] = $this->createItemWithFeatures(1);

        // Forge a payload targeting the feature of the other item.
        $this->api()->update('items', $itemB->id(), [
            'o-module-mapping:feature' => [
                ['o:id' => $idsA[0], 'o:delete' => '1'],
            ],
        ]);

        self::assertSame($idsA, $this->featureIds($itemA->id()));
        self::assertSame($idsB, $this->featureIds($itemB->id()));
    }
}
