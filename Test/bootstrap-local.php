<?php
declare(strict_types=1);

/*
 * Local bootstrap for the unit tests: runs without a Magento installation.
 * Used as: phpunit --no-configuration --bootstrap Test/bootstrap-local.php Test/Unit
 */

$moduleRoot = dirname(__DIR__);

spl_autoload_register(static function (string $class) use ($moduleRoot): void {
    $prefix = 'Furman\\ProductDocuments\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }

    $relative = str_replace('\\', DIRECTORY_SEPARATOR, substr($class, strlen($prefix)));
    $file = $moduleRoot . DIRECTORY_SEPARATOR . $relative . '.php';
    if (is_file($file)) {
        require $file;
    }
});

if (!function_exists('__')) {
    function __(string $text, mixed ...$args): string
    {
        foreach ($args as $index => $value) {
            $text = str_replace('%' . ($index + 1), (string)$value, $text);
        }

        return $text;
    }
}

// With Magento installed its global __() is used, which returns a Phrase as LocalizedException requires.
if (!class_exists('Magento\Framework\Phrase')) {
    // PHPUnit from a Laravel project brings Laravel's global __(), which needs a running application.
    // PHP looks in the namespace of the caller first, so the models always get this one.
    if (!function_exists('Furman\ProductDocuments\Model\__')) {
        eval('namespace Furman\ProductDocuments\Model; function __(string $text, mixed ...$args): string {
            foreach ($args as $index => $value) {
                $text = str_replace("%" . ($index + 1), (string)$value, $text);
            }

            return $text;
        }');
    }

    foreach ([
        'Model\\Config\\Source',
        'Block\\Product',
        'Block\\Adminhtml\\Document',
        'Block\\Adminhtml\\Report',
        'Controller\\Adminhtml\\Report',
        'Ui\\DataProvider\\Product\\Form\\Modifier',
    ] as $area) {
        if (!function_exists('Furman\\ProductDocuments\\' . $area . '\\__')) {
            eval('namespace Furman\\ProductDocuments\\' . $area . '; function __(string $text, mixed ...$args): string {
                return \\Furman\\ProductDocuments\\Model\\__($text, ...$args);
            }');
        }
    }

    if (!function_exists('Furman\ProductDocuments\Model\Import\__')) {
        eval('namespace Furman\ProductDocuments\Model\Import; function __(string $text, mixed ...$args): string {
            foreach ($args as $index => $value) {
                $text = str_replace("%" . ($index + 1), (string)$value, $text);
            }

            return $text;
        }');
    }
}

// Minimal stubs, only used when the real Magento interfaces are not available.
if (!interface_exists('Magento\Framework\App\Config\ScopeConfigInterface')) {
    eval('namespace Magento\Framework\App\Config; interface ScopeConfigInterface {
        public function getValue($path, $scopeType = null, $scopeCode = null);
        public function isSetFlag($path, $scopeType = null, $scopeCode = null);
    }');
}

if (!interface_exists('Magento\Framework\App\Config\Storage\WriterInterface')) {
    eval('namespace Magento\Framework\App\Config\Storage; interface WriterInterface {
        public function delete($path, $scope = "default", $scopeId = 0);
        public function save($path, $value, $scope = "default", $scopeId = 0);
    }');
}

if (!class_exists('Magento\Framework\App\ResourceConnection')) {
    eval('namespace Magento\Framework\App; class ResourceConnection {
        public function getConnection($resourceName = "default") { return null; }
        public function getTableName($modelEntity, $connectionName = "default") { return $modelEntity; }
    }');
}

if (!class_exists('Zend_Db_Expr')) {
    eval('class Zend_Db_Expr {
        public function __construct(private string $expression) {}
        public function __toString() { return $this->expression; }
    }');
}

if (!class_exists('Magento\Framework\Exception\LocalizedException')) {
    eval('namespace Magento\Framework\Exception; class LocalizedException extends \Exception {
        public function __construct($phrase, ?\Exception $cause = null, $code = 0) {
            parent::__construct((string)$phrase, (int)$code, $cause);
        }
    }');
}

if (!interface_exists('Magento\Framework\DataObject\IdentityInterface')) {
    eval('namespace Magento\Framework\DataObject; interface IdentityInterface {
        public function getIdentities();
    }');
}

if (!interface_exists('Magento\Framework\Event\ManagerInterface')) {
    eval('namespace Magento\Framework\Event; interface ManagerInterface {
        public function dispatch($eventName, array $data = []);
    }');
}

if (!interface_exists('Magento\Framework\Event\ObserverInterface')) {
    eval('namespace Magento\Framework\Event; interface ObserverInterface {
        public function execute(Observer $observer);
    }');
}

if (!class_exists('Magento\Framework\Event\Observer')) {
    eval('namespace Magento\Framework\Event; class Observer {
        public function __construct(private array $data = []) {}
        public function getEvent() { return $this->data["event"] ?? null; }
    }');
}

if (!interface_exists('Magento\Framework\App\RequestInterface')) {
    eval('namespace Magento\Framework\App; interface RequestInterface {
        public function getParam($key, $defaultValue = null);
    }');
}

if (!interface_exists('Magento\Framework\AuthorizationInterface')) {
    eval('namespace Magento\Framework; interface AuthorizationInterface {
        public function isAllowed($resource, $privilege = null);
    }');
}

if (!class_exists('Magento\Framework\Registry')) {
    eval('namespace Magento\Framework; class Registry {
        private array $items = [];
        public function register($key, $value, $graceful = false) { $this->items[$key] = $value; }
        public function registry($key) { return $this->items[$key] ?? null; }
    }');
}

if (!interface_exists('Magento\Framework\Data\OptionSourceInterface')) {
    eval('namespace Magento\Framework\Data; interface OptionSourceInterface {
        public function toOptionArray();
    }');
}

if (!interface_exists('Magento\Store\Model\StoreManagerInterface')) {
    eval('namespace Magento\Store\Model; interface StoreManagerInterface {
        public function getStore($storeId = null);
        public function getStores($withDefault = false, $codeKey = false);
    }');
}

if (!class_exists('Magento\Framework\View\Element\Template')) {
    eval('namespace Magento\Framework\View\Element; class Template { protected $_storeManager; }');
}

if (!class_exists('Magento\Catalog\Model\Product')) {
    eval('namespace Magento\Catalog\Model; class Product {
        const CACHE_TAG = "cat_p";
        public function __construct(private int $id = 0, private string $typeId = "simple") {}
        public function getId() { return $this->id; }
        public function getTypeId() { return $this->typeId; }
    }');
}

if (!class_exists('Magento\Framework\App\Filesystem\DirectoryList')) {
    eval('namespace Magento\Framework\App\Filesystem; class DirectoryList {
        const MEDIA = "media";
        const VAR_DIR = "var";
    }');
}

if (!class_exists('Magento\Framework\Filesystem')) {
    eval('namespace Magento\Framework; class Filesystem {
        public function getDirectoryRead($directoryCode) {}
        public function getDirectoryWrite($directoryCode) {}
    }');
}

if (!class_exists('Magento\Backend\App\Action')) {
    eval('namespace Magento\Backend\App\Action; class Context {}');
    eval('namespace Magento\Backend\App; class Action {
        protected $messageManager;
        protected $resultRedirectFactory;
        protected $_request;
        public function __construct(Action\Context $context) {}
        public function getRequest() { return $this->_request; }
    }');
}

foreach (['HttpGetActionInterface', 'HttpPostActionInterface'] as $name) {
    if (!interface_exists('Magento\Framework\App\Action\\' . $name)) {
        eval('namespace Magento\Framework\App\Action; interface ' . $name . ' { public function execute(); }');
    }
}

if (!class_exists('Magento\Framework\App\Response\Http\FileFactory')) {
    eval('namespace Magento\Framework\App\Response\Http; class FileFactory {
        public function create($fileName, $content, $baseDir = "root", $contentType = "application/octet-stream", $contentLength = null) {}
    }');
}

if (!interface_exists('Magento\Framework\App\Request\DataPersistorInterface')) {
    eval('namespace Magento\Framework\App\Request; interface DataPersistorInterface {
        public function set($key, $data);
        public function get($key);
        public function clear($key);
    }');
}

if (!interface_exists('Psr\Log\LoggerInterface')) {
    eval('namespace Psr\Log; interface LoggerInterface {
        public function critical($message, array $context = []);
    }');
}

if (!class_exists('Magento\Backend\Block\Widget\Form\Generic')) {
    eval('namespace Magento\Backend\Block\Widget\Form; class Generic {
        protected $_coreRegistry;
        protected $_formFactory;
        public function getUrl($route) { return $route; }
        public function setForm($form) {}
        protected function _prepareForm() { return $this; }
    }');
}

if (!class_exists('Magento\Store\Model\System\Store')) {
    eval('namespace Magento\Store\Model\System; class Store {
        public function getStoreValuesForForm($empty = false, $all = false) { return []; }
    }');
}

if (!class_exists('Magento\Framework\Data\Form')) {
    eval('namespace Magento\Framework\Data; class Form {
        public function addFieldset($elementId, $config, $after = false, $isAdvanced = false) {}
        public function setValues($values) {}
    }');
}

if (!class_exists('Magento\Framework\Data\FormFactory')) {
    eval('namespace Magento\Framework\Data; class FormFactory {
        public function create(array $data = []) {}
    }');
}

if (!interface_exists('Magento\Ui\DataProvider\Modifier\ModifierInterface')) {
    eval('namespace Magento\Ui\DataProvider\Modifier; interface ModifierInterface {
        public function modifyData(array $data);
        public function modifyMeta(array $meta);
    }');
}

if (!interface_exists('Magento\Catalog\Model\Locator\LocatorInterface')) {
    eval('namespace Magento\Catalog\Model\Locator; interface LocatorInterface {
        public function getProduct();
    }');
}
