<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\StateContactRequest;
use App\Models\StateContact;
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
 * Class StateContactCrudController
 *
 * @property-read CrudPanel $crud
 */
class StateContactCrudController extends CrudController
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
        CRUD::setModel(StateContact::class);
        CRUD::setRoute(config('backpack.base.route_prefix').'/state-contact');
        CRUD::setEntityNameStrings('state contact', 'state contacts');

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
        /**
         * Only apply order if the request doesn't already specify an order
         */
        if (! $this->crud->getRequest()->has('order')) {
            /**
             * Let's try to apply directly on the query so we can sort by multiple columns
             */
            $this->crud->query
                ->orderBy('state_id', 'asc')
                ->orderBy('sort_weight', 'asc');
        }

        /**
         * self-contained magic
         */
        $this->doFilterByState();

        CRUD::column('state_id')
            ->type('select')
            ->entity('state')
            ->model('App\Models\State')
            ->attribute('name')
            ->orderable(true);
        CRUD::column('name')
            ->type('text')
            ->orderable(true);
        CRUD::column('title')
            ->type('text')
            ->orderable(true);
        CRUD::column('sort_weight')
            ->type('number')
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
        CRUD::setValidation(StateContactRequest::class);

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
            'name' => 'name',
            'label' => 'Name',
            'type' => 'text',
        ]);
        CRUD::field([
            'name' => 'title',
            'label' => 'Title',
            'type' => 'textarea',
        ]);
        CRUD::field([
            'name' => 'address',
            'label' => 'Address',
            'type' => 'textarea',
        ]);
        CRUD::field([
            'name' => 'phone',
            'label' => 'Phone',
            'type' => 'text',
        ]);
        CRUD::field([
            'name' => 'phone_label',
            'label' => 'Phone Label',
            'type' => 'text',
        ]);
        CRUD::field([
            'name' => 'phone_2',
            'label' => 'Phone 2',
            'type' => 'text',
        ]);
        CRUD::field([
            'name' => 'phone_2_label',
            'label' => 'Phone 2 Label',
            'type' => 'text',
        ]);
        CRUD::field([
            'name' => 'email',
            'label' => 'Email',
            'type' => 'email',
        ]);
        CRUD::field([
            'name' => 'sort_weight',
            'label' => 'Sort Weight',
            'type' => 'number',
            'default' => 10,
        ]);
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
