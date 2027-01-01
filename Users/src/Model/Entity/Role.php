<?php
namespace Croogo\Users\Model\Entity;

use Cake\ORM\Entity;
use Cake\ORM\TableRegistry;

class Role extends Entity
{

    /**
     * parentNode
     *
     * AclBehavior::afterSave() puts the ARO of this role under the node returned here, and at the
     * root on null. A save that does not choose a parent role therefore returns the parent the
     * node already has.
     *
     * @return array|int|null Reference for AclNodesTable::node(): the chosen role, or an ARO id
     */
    public function parentNode()
    {
        if (!$this->id) {
            return null;
        }
        if ($this->isDirty('parent_id') && !empty($this->get('parent_id'))) {
            return ['model' => 'Roles', 'foreign_key' => $this->get('parent_id')];
        }

        $aros = TableRegistry::getTableLocator()->get('Croogo/Acl.Aros');
        $aro = $aros->find()
            ->select(['id', 'parent_id'])
            ->where(['model' => 'Roles', 'foreign_key' => $this->id])
            ->orderBy(['lft' => 'DESC'])
            ->first();
        if (!$aro || !$aro->parent_id || !$aros->exists(['id' => $aro->parent_id])) {
            return null;
        }

        return $aro->parent_id;
    }

    /**
     * @return string
     */
    public function nodeAlias()
    {
        return 'Role-' . $this->alias;
    }
}
