<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\StateEconomicImpactRequest;
use App\Models\StateEconomicImpact;
use App\Traits\CrudPermissionTrait;
use App\Traits\FiltersByState;
use App\Traits\SetsUpForStateAgents;
use Backpack\CRUD\app\Http\Controllers\CrudController;
use Backpack\CRUD\app\Http\Controllers\Operations\CreateOperation;
use Backpack\CRUD\app\Http\Controllers\Operations\DeleteOperation;
use Backpack\CRUD\app\Http\Controllers\Operations\ListOperation;
use Backpack\CRUD\app\Http\Controllers\Operations\ShowOperation;
use Backpack\CRUD\app\Http\Controllers\Operations\UpdateOperation;
use Backpack\CRUD\app\Library\CrudPanel\CrudPanel;
use Backpack\CRUD\app\Library\CrudPanel\CrudPanelFacade as CRUD;

/**
 * Class StateEconomicImpactCrudController
 *
 * @property-read CrudPanel $crud
 */
class StateEconomicImpactCrudController extends CrudController
{
    use CreateOperation;
    use CrudPermissionTrait;
    use DeleteOperation;
    use FiltersByState;
    use ListOperation;
    use SetsUpForStateAgents;
    use ShowOperation;
    use UpdateOperation;

    /**
     * Configure the CrudPanel object. Apply settings to all operations.
     *
     * @return void
     */
    public function setup()
    {
        CRUD::setModel(StateEconomicImpact::class);
        CRUD::setRoute(config('backpack.base.route_prefix').'/state-economic-impact');
        CRUD::setEntityNameStrings('economic impact section', 'economic impact sections');

        $this->setAccessUsingPermissions();
        $this->doSetupForStateAgent();
    }

    /**
     * Define what happens when the List operation is loaded.
     *
     * @see  https://backpackforlaravel.com/docs/crud-operation-list-entries
     *
     * @return void
     */
    protected function setupListOperation()
    {
        if (! $this->crud->getRequest()->has('order')) {
            $this->crud->query
                ->orderBy('state_id', 'asc');
        }

        /**
         * DIY filter
         */
        $this->doFilterByState();

        CRUD::column('state_id')
            ->type('select')
            ->entity('state')
            ->model('App\Models\State')
            ->attribute('name')
            ->orderable(true);
        CRUD::column('headline')
            ->type('text')
            ->orderable(true);
    }

    /**
     * Define what happens when the Create operation is loaded.
     *
     * @see https://backpackforlaravel.com/docs/crud-operation-create
     *
     * @return void
     */
    protected function setupCreateOperation()
    {
        CRUD::setValidation(StateEconomicImpactRequest::class);

        CRUD::field([
            'name' => 'state_id',
            'label' => 'State',
            'type' => 'select',
            'entity' => 'state',
            'model' => 'App\Models\State',
            'attribute' => 'name',
            // preselected by the State Hub's Add links
            'default' => request('state_id'),
        ]);
        CRUD::field([
            'name' => 'headline',
            'label' => 'Headline',
            'type' => 'text',
        ]);

        foreach (range(1, 3) as $i) {
            CRUD::field([
                'name' => "stat_{$i}_label",
                'label' => "Stat {$i} Label",
                'type' => 'text',
                'tab' => 'Stats',
            ]);
            CRUD::field([
                'name' => "stat_{$i}_value",
                'label' => "Stat {$i} Value",
                'type' => 'text',
                'tab' => 'Stats',
            ]);
        }
    }

    /**
     * Define what happens when the Update operation is loaded.
     *
     * @see https://backpackforlaravel.com/docs/crud-operation-update
     *
     * @return void
     */
    protected function setupUpdateOperation()
    {
        $this->setupCreateOperation();
    }
}
