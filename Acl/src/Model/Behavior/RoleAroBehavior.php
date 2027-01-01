<?php

namespace Croogo\Acl\Model\Behavior;

use Cake\Cache\Cache;
use Cake\Datasource\EntityInterface;
use Cake\Event\Event;
use Cake\Event\EventInterface;
use Cake\ORM\Behavior;
use Cake\ORM\Entity;
use Cake\ORM\Query;
use Cake\ORM\RulesChecker;
use Cake\Utility\Text;

/**
 * RoleAro Behavior
 *
 * @category Behavior
 * @package  Croogo.Acl.Model.Behavior
 * @version  1.0
 * @author   Fahad Ibnay Heylaal <contact@fahad19.com>
 * @license  http://www.opensource.org/licenses/mit-license.php The MIT License
 * @link     http://www.croogo.org
 */
class RoleAroBehavior extends Behavior
{

    protected array $_defaultConfig = [
        'implementedFinders' => [
            'roleHierarchy' => 'findRoleHierarchy',
        ],
    ];

    /**
     * parentNode
     *
     * @param Model $model
     * @return $mixed
     */
    public function parentNode($model)
    {
        if (!$model->id && empty($model->data)) {
            return null;
        } else {
            $id = $model->id ? $model->id : $model->data[$model->alias]['id'];
            $aro = $model->Aro->node('first', [
                'conditions' => [
                    'model' => $model->alias,
                    'foreign_key' => $id,
                    ]
                ]);
            if (!empty($aro['Aro']['foreign_key'])) {
                $return = [
                    $aro[0]['Aro']['model'] => [
                        'id' => $aro['Aro']['foreign_key']
                    ]];
            } else {
                $return = null;
            }

            return $return;
        }
    }

    /**
     * afterSave
     *
     * Update the corresponding ACO record alias
     */
    public function afterSave(\Cake\Event\EventInterface $event, Entity $entity): void
    {
        $model = $event->getSubject();
        $ref = ['model' => $model->getAlias(), 'foreign_key' => $entity->id];
        // Cake 5.3: metody behaviora na instancji tabeli deprecated
        $aro = $model->getBehavior('Acl')->node($ref)->firstOrFail();
        if (!empty($entity->alias)) {
            $aro->alias = sprintf(
                'Role-%s',
                Text::slug($entity->alias)
            );
        }
        if ($entity->isDirty('parent_id') && !empty($entity->parent_id)) {
            // parent_id is a role id, the tree needs the id of that role's ARO.
            // The two only coincide while roles and aros were filled in lockstep.
            $parentAro = $model->getBehavior('Acl')->node([
                'model' => $model->getAlias(),
                'foreign_key' => $entity->parent_id,
            ])->firstOrFail();
            $aro->parent_id = $parentAro->id;
        }
        $model->Aro->save($aro);
        Cache::clearGroup('acl', 'permissions');
    }

    /**
     * buildRules
     *
     * A parent role that allowedParents() does not offer is a validation error.
     *
     * @param \Cake\Event\EventInterface $event Model.buildRules
     * @param \Cake\ORM\RulesChecker $rules Rules of the Roles table
     * @return void
     */
    public function buildRules(EventInterface $event, RulesChecker $rules): void
    {
        $rules->add(
            function (EntityInterface $entity): bool {
                $parentId = $entity->has('parent_id') ? $entity->get('parent_id') : null;
                if (!$entity->isDirty('parent_id') || $parentId === null || $parentId === '') {
                    return true;
                }

                return is_scalar($parentId)
                    && array_key_exists((string)$parentId, $this->allowedParents($entity->get('id')));
            },
            'allowedParentRole',
            [
                'errorField' => 'parent_id',
                'message' => __d('croogo', 'This role cannot be the parent role'),
            ]
        );
    }

    /**
     * findRoleHierarchy
     *
     * Adds the place of each role in the ARO tree: lft and rght of its node, and the parent
     * role's id as parent_id (null when the node has no parent or the parent is not a role).
     * Ordered like AclNodesTable::node(), so a role with several nodes reports the one a save uses.
     */
    public function findRoleHierarchy(\Cake\ORM\Query\SelectQuery $query, array $options)
    {
        $alias = $this->_table->getAlias();
        if (!$this->_table->hasAssociation('ParentAro')) {
            $this->_table->hasOne('ParentAro', [
                'className' => 'Aros',
                'bindingKey' => 'id',
                'foreignKey' => 'foreign_key',
                'conditions' => [
                    'ParentAro.model' => $alias,
                ],
            ]);
        }

        $query
            ->contain('ParentAro')
            ->orderBy(['ParentAro.lft' => 'DESC'])
            ->formatResults(function ($resultSet) {
                $roleIds = $this->roleIdsByAro();
                foreach ($resultSet as $result) {
                    if ($result->parent_aro) {
                        $parentAroId = $result->parent_aro->parent_id;
                        $result->parent_id = $parentAroId === null ? null : ($roleIds[$parentAroId] ?? null);
                        $result->lft = $result->parent_aro->lft;
                        $result->rght = $result->parent_aro->rght;
                        $result->setDirty('parent_id', false);
                        $result->setDirty('lft', false);
                        $result->setDirty('rght', false);
                        $result->unset('parent_aro');
                    }
                }

                return $resultSet;
            });

        return $query;
    }

    /**
     * Role ids indexed by the id of their ARO node
     *
     * @return array<int, int>
     */
    protected function roleIdsByAro(): array
    {
        return $this->roleAros()->all()->combine('id', 'foreign_key')->toArray();
    }

    /**
     * ARO nodes of the roles
     *
     * @return \Cake\ORM\Query\SelectQuery
     */
    protected function roleAros(): \Cake\ORM\Query\SelectQuery
    {
        $aros = $this->_table->getAssociation('Aro')->getTarget();

        return $aros->find()
            ->select(['id', 'foreign_key', 'lft', 'rght'])
            ->where([$aros->aliasField('model') => $this->_table->getAlias()]);
    }

    /**
     * afterFind
     *
     * When 'parent_id' is present, copy its value from Aro to Role data.
     */
    public function afterFind(Model $model, $results, $primary = false)
    {
        if (!empty($results[0]['Aro']['parent_id'])) {
            $results[0][$model->alias]['parent_id'] = $results[0]['Aro']['parent_id'];

            return $results;
        }
    }

    /**
     * Retrieve a list of allowed parent roles
     *
     * Leaves out superadmin, the role itself, its descendants in the ARO tree and roles
     * without an ARO node.
     *
     * @param int|null $id Role id, null for a new role
     * @return array list of allowable parent roles in 'list' format
     */
    public function allowedParents($id = null)
    {
        if (!$this->_table->behaviors()->has('Aliasable')) {
            $this->_table->addBehavior('Croogo/Core.Aliasable');
        }
        $aliasable = $this->_table->getBehavior('Aliasable');
        if ($id !== null && $id == $aliasable->byAlias('public')) {
            return [];
        }

        $nodes = $this->roleAros()->all()->toList();
        $own = array_filter($nodes, fn ($node) => $id !== null && $node->foreign_key == $id);
        $excluded = [(int)$aliasable->byAlias('superadmin')];
        foreach ($nodes as $node) {
            foreach ($own as $ownNode) {
                if ($node->lft >= $ownNode->lft && $node->rght <= $ownNode->rght) {
                    $excluded[] = $node->foreign_key;
                }
            }
        }
        $allowed = array_diff(array_column($nodes, 'foreign_key'), $excluded);
        if (!$allowed) {
            return [];
        }

        return $this->_table->find('list')
            ->where([$this->_table->aliasField('id') . ' IN' => array_values(array_unique($allowed))])
            ->toArray();
    }

    /**
     * afterDelete
     */
    public function afterDelete(\Cake\Event\EventInterface $event): void
    {
        Cache::clearGroup('acl', 'permissions');
    }
}
