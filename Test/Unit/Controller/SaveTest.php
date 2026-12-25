<?php
declare(strict_types=1);

namespace Furman\ProductDocuments\Test\Unit\Controller;

use Furman\ProductDocuments\Block\Adminhtml\Document\Form;
use Furman\ProductDocuments\Controller\Adminhtml\Document\Save;
use Furman\ProductDocuments\Model\Config;
use Furman\ProductDocuments\Model\ResourceModel\Documents;
use Furman\ProductDocuments\Model\SaveDocument;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\Data\Form as DataForm;
use Magento\Framework\Data\FormFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Registry;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Store\Model\System\Store;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class SaveTest extends TestCase
{
    private const POST = ['form_key' => 'k', 'title' => 'Typed', 'language' => 'PL', 'skus' => 'A-1'];

    public function testRejectedInputIsShownAgainOnce(): void
    {
        $persistor = $this->persistor();
        $this->save($persistor, self::POST);

        self::assertSame(
            ['title' => 'Typed', 'language' => 'PL', 'skus' => 'A-1'],
            $persistor->data[Save::PERSISTOR_KEY]
        );

        $values = $this->formValues($persistor);
        self::assertSame('Typed', $values['title']);
        self::assertSame('PL', $values['language']);
        self::assertSame('A-1', $values['skus']);
        self::assertSame([], $values['store_ids']);
        self::assertSame([], $persistor->data);
        self::assertSame([0], $this->formValues($persistor)['store_ids']);
    }

    public function testInputOfAnotherDocumentIsNotShown(): void
    {
        $persistor = $this->persistor();
        $persistor->set(Save::PERSISTOR_KEY, ['document_id' => '3', 'title' => 'Typed']);

        self::assertArrayNotHasKey('title', $this->formValues($persistor));
    }

    private function save(DataPersistorInterface $persistor, array $post): void
    {
        $saveDocument = new class extends SaveDocument {
            public function __construct()
            {
            }

            public function execute(array $post, ?array $uploadedFile): array
            {
                // The real exception takes a Phrase, the local stub a string.
                $phrase = \Magento\Framework\Phrase::class;

                throw new LocalizedException(class_exists($phrase) ? new $phrase('rejected') : 'rejected');
            }
        };
        $request = new class ($post) {
            public function __construct(private readonly array $post)
            {
            }

            public function getPostValue(?string $key = null): mixed
            {
                return $key === null ? $this->post : ($this->post[$key] ?? null);
            }

            public function getFiles(string $name): mixed
            {
                return null;
            }
        };
        $redirects = new class {
            public function create(): object
            {
                return new class {
                    public function setPath(string $path, array $params = []): static
                    {
                        return $this;
                    }
                };
            }
        };
        $messages = new class {
            public function addErrorMessage(string $message): void
            {
            }
        };

        $controller = (new \ReflectionClass(Save::class))->newInstanceWithoutConstructor();
        $properties = [
            '_request' => $request,
            'resultRedirectFactory' => $redirects,
            'messageManager' => $messages,
            'saveDocument' => $saveDocument,
            'logger' => $this->createStub(LoggerInterface::class),
            'dataPersistor' => $persistor,
        ];
        foreach ($properties as $name => $value) {
            (new \ReflectionProperty(Save::class, $name))->setValue($controller, $value);
        }

        $controller->execute();
    }

    /**
     * @return array values given to the form of a new document
     */
    private function formValues(DataPersistorInterface $persistor): array
    {
        // The real block only accepts a Data\Form.
        $form = new class extends DataForm {
            public array $values = [];

            public function __construct()
            {
            }

            public function setUseContainer(bool $use): void
            {
            }

            public function addFieldset($elementId, $config, $after = false, $isAdvanced = false): object
            {
                return new class {
                    public function addField(string $id, string $type, array $config): void
                    {
                    }
                };
            }

            public function setValues($values): void
            {
                $this->values = $values;
            }
        };
        $factory = new class ($form) extends FormFactory {
            public function __construct(private readonly object $form)
            {
            }

            public function create(array $data = [])
            {
                return $this->form;
            }
        };
        $documents = new class extends Documents {
            public function __construct()
            {
            }

            public function getSkusByProductIds(array $ids): array
            {
                return [];
            }
        };
        $config = new Config(
            $this->createStub(ScopeConfigInterface::class),
            $this->storeManager()
        );

        $block = (new \ReflectionClass(Form::class))->newInstanceWithoutConstructor();
        $properties = [
            '_coreRegistry' => new Registry(),
            '_formFactory' => $factory,
            'documents' => $documents,
            'systemStore' => $this->createStub(Store::class),
            'dataPersistor' => $persistor,
            'config' => $config,
        ];
        foreach ($properties as $name => $value) {
            (new \ReflectionProperty(Form::class, $name))->setValue($block, $value);
        }
        // The real block builds the form action with its URL builder; the local stub has none.
        if (property_exists(Form::class, '_urlBuilder')) {
            (new \ReflectionProperty(Form::class, '_urlBuilder'))
                ->setValue($block, $this->createStub(\Magento\Framework\UrlInterface::class));
        }
        (new \ReflectionMethod(Form::class, '_prepareForm'))->invoke($block);

        return $form->values;
    }

    private function storeManager(): StoreManagerInterface
    {
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStores')->willReturn([]);

        return $storeManager;
    }

    private function persistor(): DataPersistorInterface
    {
        return new class implements DataPersistorInterface {
            public array $data = [];

            public function set($key, $data)
            {
                $this->data[$key] = $data;
            }

            public function get($key)
            {
                return $this->data[$key] ?? null;
            }

            public function clear($key)
            {
                unset($this->data[$key]);
            }
        };
    }
}
