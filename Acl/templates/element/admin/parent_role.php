<?php
echo $this->Form->input('parent_id', [
    'empty' => $this->getRequest()->getParam('action') === 'edit'
        ? __d('croogo', 'Keep the current parent')
        : __d('croogo', 'No parent role'),
    'help' => __d('croogo', 'When set, permissions from parent role are inherited'),
]);
