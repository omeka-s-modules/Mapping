<?php
namespace Mapping\Site\BlockLayout;

use Composer\Semver\Comparator;
use Doctrine\DBAL\Connection;
use Laminas\View\Renderer\PhpRenderer;
use Mapping\Form\Fieldset\TimelineFieldset;
use Mapping\Module;
use NumericDataTypes\DataType\Timestamp;
use Omeka\Api\Exception\NotFoundException;
use Omeka\Module\Manager as ModuleManager;
use Omeka\Site\BlockLayout\AbstractBlockLayout;

abstract class AbstractMap extends AbstractBlockLayout
{
    protected $moduleManager;

    protected $formElementManager;

    protected $connection;

    protected $apiManager;

    /**
     * @var \Omeka\Api\Representation\PropertyRepresentation[]
     */
    protected $timelineProperties = [];

    public function prepareForm(PhpRenderer $view)
    {
        $view->headLink()->appendStylesheet($view->assetUrl('vendor/leaflet/dist/leaflet.css', 'Mapping'));
        $view->headLink()->appendStylesheet($view->assetUrl('vendor/leaflet.fullscreen/Control.FullScreen.css', 'Mapping'));

        $view->headLink()->appendStylesheet($view->assetUrl('css/mapping-admin.css', 'Mapping'));
        $view->headLink()->appendStylesheet($view->assetUrl('css/mapping-block-form.css', 'Mapping'));

        $view->headScript()->appendFile($view->assetUrl('vendor/leaflet/dist/leaflet.js', 'Mapping'));
        $view->mappingBasemapAssets();
        $view->headScript()->appendFile($view->assetUrl('vendor/leaflet.fullscreen/Control.FullScreen.js', 'Mapping'));

        $view->headScript()->appendFile($view->assetUrl('js/mapping-block-form.js', 'Mapping'));
        $view->headScript()->appendFile($view->assetUrl('js/control.default-view.js', 'Mapping'));
    }

    public function prepareRender(PhpRenderer $view)
    {
        $view->headLink()->appendStylesheet($view->assetUrl('vendor/leaflet/dist/leaflet.css', 'Mapping'));
        $view->headLink()->appendStylesheet($view->assetUrl('vendor/leaflet.markercluster/dist/MarkerCluster.css', 'Mapping'));
        $view->headLink()->appendStylesheet($view->assetUrl('vendor/leaflet.markercluster/dist/MarkerCluster.Default.css', 'Mapping'));
        $view->headLink()->appendStylesheet($view->assetUrl('vendor/leaflet-groupedlayercontrol/dist/leaflet.groupedlayercontrol.min.css', 'Mapping'));
        $view->headLink()->appendStylesheet($view->assetUrl('vendor/leaflet.fullscreen/Control.FullScreen.css', 'Mapping'));

        $view->headLink()->appendStylesheet($view->assetUrl('css/mapping.css', 'Mapping'));

        $view->headScript()->appendFile($view->assetUrl('vendor/leaflet/dist/leaflet.js', 'Mapping'));
        $view->headScript()->appendFile($view->assetUrl('vendor/leaflet.markercluster/dist/leaflet.markercluster-src.js', 'Mapping'));
        $view->mappingBasemapAssets();
        $view->headScript()->appendFile($view->assetUrl('vendor/leaflet-groupedlayercontrol/dist/leaflet.groupedlayercontrol.min.js', 'Mapping'));
        $view->headScript()->appendFile($view->assetUrl('vendor/leaflet.fullscreen/Control.FullScreen.js', 'Mapping'));
        $view->headScript()->appendFile($view->assetUrl('vendor/Leaflet.Deflate/dist/L.Deflate.js', 'Mapping'));
        $view->headScript()->appendFile($view->assetUrl('vendor/@allmaps/leaflet/dist/bundled/allmaps-leaflet-1.9.umd.js', 'Mapping'));
        $view->headScript()->appendFile($view->assetUrl('vendor/@alcalin/leaflet-tilelayer-wmts/dist/leaflet.tilelayer.wmts.min.js', 'Mapping'));

        $view->headScript()->appendFile($view->assetUrl('js/MappingModule.js', 'Mapping'));
        $view->headScript()->appendFile($view->assetUrl('js/control.opacity.js', 'Mapping'));
        $view->headScript()->appendFile($view->assetUrl('js/control.fit-bounds.js', 'Mapping'));
        $view->headScript()->appendFile($view->assetUrl('js/control.group-select.js', 'Mapping'));
        $view->headScript()->appendFile($view->assetUrl('js/control.group-item-features.js', 'Mapping'));
        $view->headScript()->appendFile($view->assetUrl('js/mapping-block.js', 'Mapping'));
    }

    /**
     * Is the timeline feature available?
     *
     * @return bool
     */
    public function timelineIsAvailable()
    {
        // Available when the NumericDataTypes module is active and the version
        // >= 1.1.0 (when it introduced interval data type), or when the module
        // DataTypeEdtf is active.
        $module = $this->moduleManager->getModule('NumericDataTypes');
        if ($module
            && ModuleManager::STATE_ACTIVE === $module->getState()
            && Comparator::greaterThanOrEqualTo($module->getDb('version'), '1.1.0')
        ) {
            return true;
        }
        $module = $this->moduleManager->getModule('DataTypeEdtf');
        return $module && ModuleManager::STATE_ACTIVE === $module->getState();
    }

    /**
     * Get timeline options.
     *
     * @see https://timeline.knightlab.com/docs/options.html
     * @param srray $data
     * @return array
     */
    public function getTimelineOptions(array $data)
    {
        $options = [
            'debug' => false,
            'timenav_position' => 'bottom',
            'zoom_sequence' => [0.5, 1, 2, 3, 5, 8, 13, 21, 34, 55, 89, 144, 233, 377],
        ];
        if (isset($data['timeline']['timeline_theme']) && $data['timeline']['timeline_theme']) {
            $options['theme'] = $data['timeline']['timeline_theme'];
        }
        return $options;
    }

    /**
     * Get timeline data.
     *
     * @see https://timeline.knightlab.com/docs/json-format.html
     * @param array $events
     * @param array $data
     * @param PhpRenderer $view
     * @return array
     */
    public function getTimelineData(array $events, array $data, PhpRenderer $view)
    {
        $timelineData = [
            'title' => null,
            'events' => $events,
        ];
        // Set the timeline title.
        if (isset($data['timeline']['title_headline']) || isset($data['timeline']['title_text'])) {
            $timelineData['title'] = [
                'text' => [
                    'headline' => $data['timeline']['title_headline'],
                    'text' => $data['timeline']['title_text'],
                ],
            ];
        }
        return $timelineData;
    }

    /**
     * Get a timeline event.
     *
     * @see https://timeline.knightlab.com/docs/json-format.html#json-slide
     * @param int $itemId
     * @param array $dataTypeProperties
     * @return array
     */
    /**
     * Get the ids of the items to set on the timeline, a sample of 100 by date.
     *
     * Only the items with a date value of a timeline property are kept, so the
     * items without date are not read one by one. When there are more items,
     * they are sorted by date and sampled at regular intervals, so the sample
     * represents the whole period.
     */
    public function getTimelineItemIds(array $itemsQuery, array $dataTypeProperties): array
    {
        // TimelineJS is not usable with too many events, and each event requires
        // to read its item.
        $maxEvents = 100;

        // The items without features are skipped early, and the edtf values
        // without start date (invalid or open) too.
        $tables = [
            'numeric:timestamp' => ['numeric_data_types_timestamp', '`t`.`value`', ''],
            'numeric:interval' => ['numeric_data_types_interval', '`t`.`value`', ''],
            'edtf:date' => ['data_type_edtf', '`t`.`value_min_date`', ' AND `t`.`value_min_date` <> ' . PHP_INT_MIN],
        ];
        // Dates of the items, keyed by item id. The scales of the data types
        // differ, so the dates are compared only inside the first property that
        // dates an item.
        $dates = [];
        foreach ($dataTypeProperties as $dataTypeProperty) {
            $parts = explode(':', $dataTypeProperty);
            [$table, $column, $condition] = $tables[$parts[0] . ':' . ($parts[1] ?? '')] ?? [null, null, ''];
            if ($table && !empty($parts[2])) {
                $dates += $this->connection->fetchAllKeyValue(
                    "SELECT `t`.`resource_id`, MIN($column) FROM `$table` `t` JOIN `mapping_feature` `f` ON `f`.`item_id` = `t`.`resource_id` WHERE `t`.`property_id` = ?$condition GROUP BY `t`.`resource_id`",
                    [(int) $parts[2]]
                );
            }
        }
        if (isset($itemsQuery['id'])) {
            $queryIds = is_array($itemsQuery['id']) ? $itemsQuery['id'] : explode(',', (string) $itemsQuery['id']);
            $dates = array_intersect_key($dates, array_flip(array_map('intval', $queryIds)));
        }
        if (!$dates) {
            return [];
        }

        // Keep the items visible on the site, then sample them by date.
        $itemsQuery['id'] = array_keys($dates);
        $itemsQuery['has_features'] = true;
        $itemsQuery['limit'] = 100000;
        $ids = array_values($this->apiManager->search('items', $itemsQuery, ['returnScalar' => 'id'])->getContent());
        $total = count($ids);
        if ($total <= $maxEvents) {
            return $ids;
        }
        usort($ids, fn ($a, $b) => $dates[$a] <=> $dates[$b]);
        $sample = [];
        for ($i = 0; $i < $maxEvents; $i++) {
            $sample[] = $ids[intdiv($i * ($total - 1), $maxEvents - 1)];
        }
        return $sample;
    }

    public function getTimelineEvent($itemId, array $dataTypeProperties, $view)
    {
        $query = [
            'id' => $itemId,
            'has_features' => true,
        ];
        $item = $view->api()->searchOne('items', $query)->getContent();
        if (!$item) {
            // This item has no features.
            return;
        }
        $property = null;
        $dataType = null;
        $value = null;
        foreach ($dataTypeProperties as $dataTypeProperty) {
            $dataTypeProperty = explode(':', $dataTypeProperty);
            if (!array_key_exists($dataTypeProperty[2], $this->timelineProperties)) {
                try {
                    $this->timelineProperties[$dataTypeProperty[2]] = $view->api()->read('properties', $dataTypeProperty[2])->getContent();
                } catch (NotFoundException $e) {
                    $this->timelineProperties[$dataTypeProperty[2]] = null;
                }
            }
            $property = $this->timelineProperties[$dataTypeProperty[2]];
            if (!$property) {
                // Invalid property.
                continue;
            }
            $dataType = TimelineFieldset::TIMELINE_DATA_TYPES[$dataTypeProperty[0] . ':' . $dataTypeProperty[1]] ?? null;
            if (!$dataType) {
                continue;
            }
            $value = $item->value($property->term(), ['type' => $dataType]);
            if ($value) {
                // Set only the first matching numeric value.
                break;
            }
        }
        if (!$value) {
            // This item has no numeric values.
            return;
        }

        // Set the unique ID and "text" object.
        $title = $item->value('dcterms:title');
        $description = $item->value('dcterms:description');
        $event = [
            'unique_id' => (string) $item->id(), // must cast to string
            'text' => [
                'headline' => $item->link($item->displayTitle(null, $view->lang()), null, ['target' => '_blank']),
                'text' => $item->displayDescription(),
            ],
        ];

        // Set the "media" object.
        $media = $item->primaryMedia();
        if ($media) {
            $event['media'] = [
                'url' => $media->thumbnailUrl('large'),
                'thumbnail' => $media->thumbnailUrl('medium'),
                'link' => $item->url(),
                'alt' => $media->altTextResolved(),
            ];
        }

        // Set the start and end "date" objects.
        if ('edtf' === $dataType) {
            $dates = $this->getEdtfTimelineDates($item->id(), $property->id());
            if (!$dates) {
                return;
            }
            $event += $dates;
            $event['display_date'] = trim(strip_tags($value->asHtml()));
        } elseif ('numeric:timestamp' === $dataType) {
            $dateTime = Timestamp::getDateTimeFromValue($value->value());
            $event['start_date'] = [
                'year' => $dateTime['year'],
                'month' => $dateTime['month'],
                'day' => $dateTime['day'],
                'hour' => $dateTime['hour'],
                'minute' => $dateTime['minute'],
                'second' => $dateTime['second'],
            ];
        } elseif ('numeric:interval' === $dataType) {
            [$intervalStart, $intervalEnd] = explode('/', $value->value());
            $dateTimeStart = Timestamp::getDateTimeFromValue($intervalStart);
            $event['start_date'] = [
                'year' => $dateTimeStart['year'],
                'month' => $dateTimeStart['month'],
                'day' => $dateTimeStart['day'],
                'hour' => $dateTimeStart['hour'],
                'minute' => $dateTimeStart['minute'],
                'second' => $dateTimeStart['second'],
            ];
            $dateTimeEnd = Timestamp::getDateTimeFromValue($intervalEnd, false);
            $event['end_date'] = [
                'year' => $dateTimeEnd['year'],
                'month' => $dateTimeEnd['month_normalized'],
                'day' => $dateTimeEnd['day_normalized'],
                'hour' => $dateTimeEnd['hour_normalized'],
                'minute' => $dateTimeEnd['minute_normalized'],
                'second' => $dateTimeEnd['second_normalized'],
            ];
            // Format as NumericDataTypes renders intervals, so the timeline
            // agrees with item pages. Formatting the DateTime directly prints
            // the raw signed year, e.g. "-0001" rather than "1 BC".
            $event['display_date'] = sprintf(
                '%s — %s',
                Timestamp::getFormattedDateTimeFromValue($intervalStart, true, ['lang' => $view->lang()]),
                Timestamp::getFormattedDateTimeFromValue($intervalEnd, false, ['lang' => $view->lang()])
            );
        }
        return $event;
    }

    /**
     * Get the timeline start and end dates of the first edtf value of an item.
     *
     * The dates are the bounds indexed by the module DataTypeEdtf, packed as
     * (year + offset) * 10000 + month * 100 + day.
     */
    protected function getEdtfTimelineDates(int $itemId, int $propertyId): ?array
    {
        $row = $this->connection->fetchAssociative(
            'SELECT `value_min_date`, `value_max_date` FROM `data_type_edtf` WHERE `resource_id` = ? AND `property_id` = ? AND `value_min_date` <> ' . PHP_INT_MIN . ' ORDER BY `id` LIMIT 1',
            [$itemId, $propertyId]
        );
        if (!$row) {
            return null;
        }
        $unpack = function ($packed): array {
            $packed = (int) $packed;
            return [
                'year' => intdiv($packed, 10000) - \DataTypeEdtf\DataType\Edtf::YEAR_OFFSET,
                'month' => intdiv($packed % 10000, 100),
                'day' => $packed % 100,
            ];
        };
        $dates = ['start_date' => $unpack($row['value_min_date'])];
        if ((int) $row['value_max_date'] !== PHP_INT_MAX) {
            $dates['end_date'] = $unpack($row['value_max_date']);
        }
        return $dates;
    }

    public function setFormElementManager($formElementManager)
    {
        $this->formElementManager = $formElementManager;
    }

    public function setModuleManager(ModuleManager $moduleManager)
    {
        $this->moduleManager = $moduleManager;
    }

    public function setConnection(Connection $connection)
    {
        $this->connection = $connection;
    }

    public function setApiManager($apiManager)
    {
        $this->apiManager = $apiManager;
    }
}
