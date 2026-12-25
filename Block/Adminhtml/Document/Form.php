<?php
declare(strict_types=1);

namespace Furman\ProductDocuments\Block\Adminhtml\Document;

use Furman\ProductDocuments\Controller\Adminhtml\Document\Save;
use Furman\ProductDocuments\Model\Config;
use Furman\ProductDocuments\Model\ResourceModel\Documents;
use Magento\Backend\Block\Template\Context;
use Magento\Backend\Block\Widget\Form\Generic;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\Data\FormFactory;
use Magento\Framework\Registry;
use Magento\Store\Model\System\Store as SystemStore;

class Form extends Generic
{
    public function __construct(
        Context $context,
        Registry $registry,
        FormFactory $formFactory,
        private readonly Documents $documents,
        private readonly SystemStore $systemStore,
        private readonly DataPersistorInterface $dataPersistor,
        private readonly Config $config,
        array $data = []
    ) {
        parent::__construct($context, $registry, $formFactory, $data);
    }

    protected function _prepareForm()
    {
        $document = (array)$this->_coreRegistry->registry('furman_document');
        $id = (int)($document['document_id'] ?? 0);

        $form = $this->_formFactory->create(['data' => [
            'id' => 'edit_form',
            'action' => $this->getUrl('*/*/save'),
            'method' => 'post',
            'enctype' => 'multipart/form-data',
        ]]);
        $form->setUseContainer(true);
        $fieldset = $form->addFieldset('document', ['legend' => __('Document')]);

        if ($id) {
            $fieldset->addField('document_id', 'hidden', ['name' => 'document_id']);
        }
        $fieldset->addField('title', 'text', ['name' => 'title', 'label' => __('Title'), 'required' => true]);
        $types = [];
        foreach ($this->config->getDocumentTypes() as $code => $label) {
            $types[$code] = __($label);
        }
        $currentType = (string)($document['type'] ?? '');
        if ($currentType !== '') {
            $types[$currentType] ??= __($this->config->getTypeLabel($currentType));
        }
        $languages = [];
        foreach (array_merge($this->config->getLanguages(), [(string)($document['language'] ?? '')]) as $code) {
            if ($code !== '') {
                $languages[$code] = $code;
            }
        }
        $fieldset->addField('type', 'select', ['name' => 'type', 'label' => __('Type'), 'options' => $types]);
        $fieldset->addField('language', 'select', [
            'name' => 'language',
            'label' => __('Language'),
            'required' => true,
            'options' => $languages,
        ]);
        $fieldset->addField('version', 'text', ['name' => 'version', 'label' => __('Version')]);
        $fieldset->addField('issue_date', 'date', [
            'name' => 'issue_date',
            'label' => __('Issue Date'),
            'date_format' => 'yyyy-MM-dd',
        ]);
        $fieldset->addField('is_active', 'select', [
            'name' => 'is_active',
            'label' => __('Active'),
            'options' => [1 => __('Yes'), 0 => __('No')],
        ]);
        $fieldset->addField('store_ids', 'multiselect', [
            'name' => 'store_ids[]',
            'label' => __('Store Views'),
            'required' => true,
            'values' => $this->systemStore->getStoreValuesForForm(false, true),
        ]);
        $fieldset->addField('sort_order', 'text', ['name' => 'sort_order', 'label' => __('Sort Order')]);
        $fieldset->addField('file', 'file', [
            'name' => 'file',
            'label' => __('PDF file'),
            'required' => !$id,
            'note' => $id ? __('Leave empty to keep the current file.') : '',
        ]);
        $fieldset->addField('skus', 'textarea', [
            'name' => 'skus',
            'label' => __('SKUs'),
            'note' => __('One SKU per line or comma separated.'),
        ]);

        $values = $document ?: ['is_active' => 1, 'sort_order' => 0, 'store_ids' => [0]];
        $values['skus'] = implode("\n", $this->documents->getSkusByProductIds($document['product_ids'] ?? []));
        $form->setValues(array_replace($values, $this->takeRejectedInput($id)));
        $this->setForm($form);

        return parent::_prepareForm();
    }

    /**
     * What was typed into this form before the save was rejected; read once.
     */
    private function takeRejectedInput(int $id): array
    {
        $input = $this->dataPersistor->get(Save::PERSISTOR_KEY);
        $this->dataPersistor->clear(Save::PERSISTOR_KEY);
        if (!is_array($input) || (int)($input['document_id'] ?? 0) !== $id) {
            return [];
        }

        // An unselected multiselect is not posted at all.
        return array_intersect_key($input, array_flip(Save::KEPT_FIELDS)) + ['store_ids' => []];
    }
}
