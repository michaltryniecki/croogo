<?php
declare(strict_types=1);

namespace Croogo\Core\Test\TestCase\View;

use Cake\Http\ServerRequest;
use Cake\ORM\Entity;
use Cake\View\View;
use Croogo\Core\View\Helper\CroogoHelper;
use Croogo\Core\View\Helper\LayoutHelper;
use Croogo\Core\View\Helper\ThemeHelper;
use PHPUnit\Framework\TestCase;

class AdminIndexTest extends TestCase
{
    /**
     * @return void
     */
    public function testDisplayOptionsBelongToOneColumnOnly(): void
    {
        $request = new ServerRequest(['params' => ['plugin' => 'Products'], 'query' => ['chooser' => 1]]);
        $view = new class ($request) extends View {
            protected string $name = 'Products';

            /**
             * @param array $fields Column definitions for the list.
             * @return string
             */
            public function renderIndex(array $fields): string
            {
                return $this->_evaluate(dirname(__DIR__, 3) . '/templates/Common/admin_index.php', [
                    'products' => [new Entity(['id' => 1]), new Entity(['id' => 2])],
                    'displayFields' => $fields,
                ]);
            }
        };
        foreach (['title', 'action-buttons', 'search', 'table-heading'] as $block) {
            $view->assign($block, $block);
        }
        $view->helpers()->set('Theme', $this->createStub(ThemeHelper::class));
        $view->helpers()->set('Croogo', $this->createStub(CroogoHelper::class));
        $view->loadHelper('Html');
        $layout = $this->createStub(LayoutHelper::class);
        $view->helpers()->set('Layout', $layout);
        $calls = [];
        $layout->method('displayField')->willReturnCallback(
            static function ($item, $model, $field, $options) use (&$calls) {
                $calls[] = [$model, $field, $options];

                return $field;
            }
        );

        $linked = ['type' => 'boolean', 'url' => ['action' => 'view'], 'options' => ['class' => 'label']];
        $html = $view->renderIndex([
            'sku' => ['label' => 'SKU', 'sort' => true],
            'Group.active' => $linked,
            'title' => ['sort' => false],
            ['val' => 'code', 'url' => ['action' => 'edit']],
        ]);
        $plain = ['type' => 'text', 'url' => [], 'options' => []];
        $row = [
            ['Product', 'sku', $plain],
            ['Group', 'active', $linked],
            ['Product', 'title', $plain],
            ['Product', 'code', array_replace($plain, ['url' => ['action' => 'edit']])],
        ];
        $this->assertSame([...$row, ...$row], $calls);
        $this->assertStringContainsString('<td>title</td>', $html);
    }
}
