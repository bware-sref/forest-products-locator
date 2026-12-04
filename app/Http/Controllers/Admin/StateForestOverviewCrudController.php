<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\StateForestOverviewRequest;
use App\Models\StateForestOverview;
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
 * Class StateForestOverviewCrudController
 *
 * @property-read CrudPanel $crud
 */
class StateForestOverviewCrudController extends CrudController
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
        CRUD::setModel(StateForestOverview::class);
        CRUD::setRoute(config('backpack.base.route_prefix').'/state-forest-overview');
        CRUD::setEntityNameStrings('state forest overview', 'state forest overviews');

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
            $this->crud->orderBy('state_id', 'asc');
        }

        /**
         * Add our DIY filter, even though it's not super useful here.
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
        CRUD::setValidation(StateForestOverviewRequest::class);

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
        CRUD::field([
            'name' => 'body',
            'label' => 'Body',
            'type' => 'ckeditor',
        ]);
        CRUD::field([
            'name' => 'image',
            'label' => 'Image',
            'type' => 'upload',
            'disk' => 'public',
            'withFiles' => true,
        ]);

        foreach (range(1, 4) as $i) {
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

    /**
     * To delete files when DB entries are deleted, we can use setupDeleteOperation() to
     * inform what files to delete.
     * We could also add a handler for the Delete event to the model.
     */
    protected function setupDeleteOperation(): void
    {
        CRUD::field('image')
            ->type('upload')
            ->withFiles();
    }
}
