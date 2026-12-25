<?php
declare(strict_types=1);

namespace Furman\ProductDocuments\Block\Adminhtml;

use Magento\Backend\Block\Widget\Grid\Container;

class Document extends Container
{
    protected function _construct()
    {
        $this->_blockGroup = 'Furman_ProductDocuments';
        $this->_controller = 'adminhtml_document';
        $this->_headerText = __('Product Documents');
        $this->_addButtonLabel = __('Add Document');
        parent::_construct();
    }
}
