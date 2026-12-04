<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\CountyRequest;
use App\Models\County;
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
 * Class CountyCrudController
 *
 * @property-read CrudPanel $crud
 */
class CountyCrudController extends CrudController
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
        CRUD::setModel(County::class);
        CRUD::setRoute(config('backpack.base.route_prefix').'/county');
        CRUD::setEntityNameStrings('county', 'counties');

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
        // CRUD::setFromDb(); // set columns from db columns.

        if (! $this->crud->getRequest()->has('order')) {
            $this->crud
                ->orderBy('state_id', 'asc')
                ->orderBy('name', 'asc');
        }

        /**
         * DIY filter
         */
        $this->doFilterByState();

        /**
         * Columns can be defined using the fluent syntax:
         * - CRUD::column('price')->type('number');
         */
        CRUD::column('state_id')
            ->type('select')
            ->entity('state')
            ->model('App\Models\State')
            ->attribute('name');
        CRUD::column('name')->type('text');
        CRUD::column('type')->type('text');
        CRUD::column('full_name')->type('text');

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
        CRUD::setValidation(CountyRequest::class);
        // CRUD::setFromDb(); // set fields from db columns.

        /**
         * Fields can be defined using the fluent syntax:
         * - CRUD::field('price')->type('number');
         */
        CRUD::field('name')->type('text');
        CRUD::field('type')->type('text');
        CRUD::field('full_name')->type('text');
        CRUD::field('state_id')
            ->type('select')
            ->entity('state')
            ->model('App\Models\State')
            ->attribute('name');
        CRUD::field('county_code')->type('text');
        CRUD::field('state_code')->type('text');
        CRUD::field('latitude')->type('number');
        CRUD::field('longitude')->type('number');
        CRUD::field('fips_code')->type('text');
        CRUD::field('gnis_code')->type('text');
        CRUD::field('geo_shape')->type('text');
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
