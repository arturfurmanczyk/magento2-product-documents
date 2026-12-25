<?php
declare(strict_types=1);

namespace Furman\ProductDocuments\Block\Adminhtml\Document;

use Magento\Backend\Block\Widget\Form\Container;

class Edit extends Container
{
    protected function _construct()
    {
        $this->_objectId = 'id';
        $this->_blockGroup = 'Furman_ProductDocuments';
        $this->_controller = 'adminhtml_document';
        parent::_construct();

        if ($this->getRequest()->getParam('id')) {
            // Delete accepts POST only.
            $this->buttonList->update('delete', 'onclick', sprintf(
                'deleteConfirm(%s, %s, {"data": {}})',
                json_encode((string)__('Are you sure you want to delete this document?'), JSON_HEX_APOS),
                json_encode($this->getDeleteUrl())
            ));
        }
    }

    protected function _prepareLayout()
    {
        // Added here so the parent does not look for the default Document\Edit\Form class.
        $this->addChild('form', Form::class);

        return parent::_prepareLayout();
    }
}
