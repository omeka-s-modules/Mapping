<?php
namespace Mapping\Service\Form\Fieldset;

use Interop\Container\ContainerInterface;
use Mapping\Form\Fieldset\TimelineFieldset;
use Laminas\ServiceManager\Factory\FactoryInterface;
use Omeka\Module\Manager as ModuleManager;

class TimelineFieldsetFactory implements FactoryInterface
{
    public function __invoke(ContainerInterface $services, $requestedName, ?array $options = null)
    {
        $fieldset = new TimelineFieldset;
        $fieldset->setHtmlPurifier($services->get('Omeka\HtmlPurifier'));
        $fieldset->setTimelinePropertyOptions($this->timelinePropertyOptions($services));
        return $fieldset;
    }

    /**
     * Get the properties that can populate the timeline, grouped by data type.
     *
     * The properties are the ones set with a timeline data type in a resource
     * template, and, for EDTF, the ones with indexed values too.
     */
    protected function timelinePropertyOptions(ContainerInterface $services): array
    {
        $moduleManager = $services->get('Omeka\ModuleManager');
        $isActive = function (string $moduleName) use ($moduleManager): bool {
            $module = $moduleManager->getModule($moduleName);
            return $module && $module->getState() === ModuleManager::STATE_ACTIVE;
        };

        // Map the value data type to the stored prefix "namespace:type".
        $dataTypes = [];
        if ($isActive('NumericDataTypes')) {
            $dataTypes['numeric:timestamp'] = 'numeric:timestamp';
            $dataTypes['numeric:interval'] = 'numeric:interval';
        }
        if ($isActive('DataTypeEdtf')) {
            $dataTypes['edtf'] = 'edtf:date';
        }
        if (!$dataTypes) {
            return [];
        }

        /** @var \Doctrine\DBAL\Connection $connection */
        $connection = $services->get('Omeka\Connection');

        $propertyIds = array_fill_keys(array_values($dataTypes), []);
        $rows = $connection->fetchAllAssociative(
            'SELECT DISTINCT `property_id`, `data_type` FROM `resource_template_property` WHERE `data_type` IS NOT NULL'
        );
        foreach ($rows as $row) {
            foreach (json_decode((string) $row['data_type'], true) ?: [] as $dataType) {
                if (isset($dataTypes[$dataType])) {
                    $propertyIds[$dataTypes[$dataType]][(int) $row['property_id']] = true;
                }
            }
        }
        if (isset($propertyIds['edtf:date'])) {
            foreach ($connection->fetchFirstColumn('SELECT DISTINCT `property_id` FROM `data_type_edtf`') as $propertyId) {
                $propertyIds['edtf:date'][(int) $propertyId] = true;
            }
        }

        $allIds = array_keys(array_replace(...array_values($propertyIds)));
        if (!$allIds) {
            return [];
        }
        $labels = $connection->fetchAllKeyValue(
            'SELECT `property`.`id`, `property`.`label` FROM `property` WHERE `property`.`id` IN (?) ORDER BY `property`.`label`',
            [$allIds],
            [\Doctrine\DBAL\Connection::PARAM_INT_ARRAY]
        );

        $groupLabels = [
            'numeric:timestamp' => 'Timestamp', // @translate
            'numeric:interval' => 'Interval', // @translate
            'edtf:date' => 'EDTF', // @translate
        ];
        $valueOptions = [];
        foreach ($propertyIds as $prefix => $ids) {
            $groupOptions = [];
            foreach ($labels as $propertyId => $label) {
                if (isset($ids[$propertyId])) {
                    $groupOptions[$prefix . ':' . $propertyId] = $label;
                }
            }
            if ($groupOptions) {
                $valueOptions[$prefix] = [
                    'label' => $groupLabels[$prefix],
                    'options' => $groupOptions,
                ];
            }
        }
        return $valueOptions;
    }
}
