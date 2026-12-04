<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\StateForestTypeRequest;
use App\Models\StateForestType;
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
 * Class StateForestTypeCrudController
 *
 * @property-read CrudPanel $crud
 */
class StateForestTypeCrudController extends CrudController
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
        CRUD::setModel(StateForestType::class);
        CRUD::setRoute(config('backpack.base.route_prefix').'/state-forest-type');
        CRUD::setEntityNameStrings('regional forest type', 'regional forest types');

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
                ->orderBy('state_id', 'asc')
                ->orderBy('sort_weight', 'asc');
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
        CRUD::setValidation(StateForestTypeRequest::class);

        CRUD::field('state_id')
            ->label('State')
            ->type('select')
            ->entity('state')
            ->model('App\Models\State')
            ->attribute('name')
            // preselected by the State Hub's Add links
            ->default(request('state_id'));

        CRUD::field('title')
            ->label('Title')
            ->type('text');

        CRUD::field('description')
            ->label('Description')
            ->type('textarea');

        CRUD::field('icon')
            ->label('Icon')
            ->type('upload')
            ->disk('public')
            /**
             * Backpack's uploader has its own extension allowlist (FileExtensions::DEFAULT_ALLOWED), separate from
             * request validation, and it leaves svg out on purpose (SVGs can carry scripts). Opt this field back in.
             */
            ->withFiles(['allowedExtensions' => ['svg', 'png']])
            ->hint('SVG icon to render alongside this forest type.');

        CRUD::field('sort_weight')
            ->label('Sort Weight')
            ->type('number')
            ->default(10);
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

    /**
     * To delete files when DB entries are deleted, we can use setupDeleteOperation() to
     * inform what files to delete.
     * We could also add a handler for the Delete event to the model.
     */
    protected function setupDeleteOperation(): void
    {
        CRUD::field('icon')
            ->type('upload')
            ->withFiles();
    }
}
