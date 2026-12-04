<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PublicationStatus;
use App\Http\Controllers\Admin\Operations\MillImportOperation;
use App\Http\Requests\ImportMillRequest;
use App\Http\Requests\MillRequest;
use App\Imports\MillsCrudImport;
use App\Jobs\GeocodeMill;
use App\Models\Mill;
use App\Models\Scopes\ApprovedScope;
use App\Models\User;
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
use Illuminate\Support\Facades\Log;

/**
 * Class MillCrudController
 *
 * @property-read CrudPanel $crud
 */
class MillCrudController extends CrudController
{
    use Concerns\LogsRelationChanges;
    use CreateOperation { store as traitStore; }
    use CrudPermissionTrait;
    use DeleteOperation;
    use FiltersByState;
    use ListOperation;
    // use \RedSquirrelStudio\LaravelBackpackImportOperation\ImportOperation;
    use MillImportOperation;

    use SetsUpForStateAgents;
    use ShowOperation;
    use UpdateOperation { update as traitUpdate; }

    /**
     * Configure the CrudPanel object. Apply settings to all operations.
     *
     * @return void
     */
    public function setup()
    {
        CRUD::setModel(Mill::class);
        /**
         * The public site only shows approved mills (ApprovedScope). Admins need all of them,
         * or a mill set to Pending can't be found again to approve it.
         * Backpack carries removed scopes into list, show, edit, update and delete lookups.
         */
        CRUD::addClause('withoutGlobalScope', ApprovedScope::class);
        CRUD::setRoute(config('backpack.base.route_prefix').'/mill');
        CRUD::setEntityNameStrings('mill', 'mills');

        $this->setAccessUsingPermissions();

        $this->doSetupForStateAgent();
        /**
         * Restrict State Agent actions to Mills in their state
         *
         * @var mixed
         */
        // $user = backpack_user();
        // if ($user?->isStateAgent()) {
        //     // Log::debug("\n".self::class."::setup():\n restricting mill access for state agent user #{$user->id}");
        //     CRUD::operation(['show', 'update', 'delete'], function () {
        //         CRUD::setAccessCondition(['show', 'update', 'delete'], function ($entry) {
        //             return $entry->state_id === backpack_user()->state_id;
        //         });
        //     });
        // }
    }

    public function store()
    {
        $response = $this->logRelationChanges(['millTypes', 'woodSpecies'], fn () => $this->traitStore());
        $this->geocodeIfNeeded($this->crud->entry);

        return $response;
    }

    public function update()
    {
        $response = $this->logRelationChanges(['millTypes', 'woodSpecies'], fn () => $this->traitUpdate());
        $this->geocodeIfNeeded($this->crud->entry);

        return $response;
    }

    /**
     * Geocode a mill saved here when it has no coordinates or its address changed (Mill flags needs_geocode).
     * GeocodeMill itself decides between a forward and a reverse lookup, and skips mills that don't need one.
     * Not for mills with neither address nor coordinates: GeocodeMill would mark those Invalid, which hides them,
     * and an admin save shouldn't do that.
     * allowFailures so a lookup error is logged rather than failing the save (on a sync queue it runs inline).
     */
    protected function geocodeIfNeeded(?Mill $mill): void
    {
        if (! $mill || ! ($mill->hasAddress() || $mill->hasLatLng())) {
            return;
        }

        if ($mill->needs_geocode || ! $mill->hasLatLng()) {
            GeocodeMill::dispatch($mill, allowFailures: true);
        }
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

        /**
         * DIY filter
         * BTW, doFilterByState() now handles filtering list views for state agents on all CRUD controllers that use it.
         * Should possibly make it remove the Add button for things there can only be one of, such as Hero, ForestOverview, EconomicImpact, and ForestryAgency.
         * On second thought, those CRUD controllers should be responsible for that.
         */
        $this->doFilterByState();

        /**
         * Apply order if it's in the request
         */
        if (! $this->crud->getRequest()->has('order')) {
            $this->crud->orderBy('mill_name', 'asc');
        }

        /**
         * Because List and Show can sorta share setup, it might be useful to extract the stuff below into a
         * separate method that can be used by both.
         * Except!
         * Show(Preview) can use tabs and List cannot.
         */

        /**
         * Columns can be defined using the fluent syntax:
         * - CRUD::column('price')->type('number');
         */
        CRUD::column('mill_name')
            ->type('text')
            ->orderable(true);
        // match_id just cruds it up
        // CRUD::column([
        //     'name' => 'match_id',
        //     'label' => 'Match ID',
        // ])->type('text');
        CRUD::column('physical_address')
            ->type('text');
        CRUD::column('physical_city')
            ->type('text');
        CRUD::column('state_id')
            ->type('select')
            ->entity('state')
            ->model('App\Models\State')
            ->attribute('name')
            ->orderable(true);
        CRUD::column('physical_zip')
            ->type('text');
        CRUD::column('telephone')
            ->type('text');
        CRUD::column('email')
            ->type('email');
        CRUD::column('web_site')
            ->type('text');
        // that's all for now folks
        // the page width is filled
        // CRUD::column('fax')->type('text');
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
        CRUD::setValidation(MillRequest::class);

        /**
         * Fields can be defined using the fluent syntax:
         * - CRUD::field('price')->type('number');
         */
        // this will be a read-only field that just shows the mill ID for reference
        // CRUD::field('id')
        //     ->type('text')
        //     ->attributes(['readonly' => 'readonly']);

        // the mill name should sit above the tabs for easy reference and should be editable from the main info tab
        CRUD::field('mill_name')
            ->label('Mill Name')
            ->type('text');
        // ->tab('Basic Information');

        // basic info fields
        // match_id is a unique identifier that will be used to link mills to mill edits. It should be generated automatically and not editable by the user.
        // arguably, it shouldn't even be shown to the user
        // CRUD::field('match_id')
        //     ->label('Match ID')
        //     ->type('text')
        //     ->attributes([
        //         'readonly' => 'readonly',
        //         'disabled' => 'disabled',
        //     ])
        //     ->tab('Basic Information');

        /**
         * Basic information
         */
        CRUD::field('year')
            ->label('Year Established')
            ->type('text')
            ->tab('Basic Information');
        CRUD::field('size')
            ->label('Mill Size')
            ->type('text')
            ->tab('Basic Information');
        CRUD::field('status')
            ->label('Status')
            ->hint('Hide a mill without deleting it by setting its publication status to "Pending"')
            ->type('enum')
            ->enum_class(PublicationStatus::class)
            ->tab('Basic Information');

        /**
         * physical address fields
         */
        CRUD::field('physical_address')
            ->label('Street Address')
            ->type('text')
            ->tab('Physical Address');
        CRUD::field('physical_city')
            ->label('City')
            ->type('text')
            ->tab('Physical Address');
        CRUD::field('state_id')
            ->label('State')
            ->type('select')
            ->entity('state')
            ->model('App\Models\State')
            ->attribute('name')
            ->tab('Physical Address');
        CRUD::field('physical_zip')
            ->label('Zip Code')
            ->type('text')
            ->tab('Physical Address');
        CRUD::field('latitude')
            ->label('Latitude')
            ->type('number')
            ->attributes([
                'step' => 'any',
            ])
            ->tab('Physical Address');
        CRUD::field('longitude')
            ->label('Longitude')
            ->type('number')
            ->attributes([
                'step' => 'any',
            ])
            ->tab('Physical Address');
        // omitting county_id for the time being because it really should be limited by state_id and that would require a custom field type

        /**
         * mailing address fields
         */
        CRUD::field('mailing_address')
            ->label('Street Address')
            ->type('text')
            ->tab('Mailing Address');
        CRUD::field('mailing_city')
            ->label('City')
            ->type('text')
            ->tab('Mailing Address');
        CRUD::field('mailing_state_id')
            ->label('State')
            ->type('select')
            ->entity('mailingState')
            ->model('App\Models\State')
            ->attribute('name')
            ->tab('Mailing Address');
        CRUD::field('mailing_zip')
            ->label('Zip Code')
            ->type('text')
            ->tab('Mailing Address');

        // omitting county_id for the time being because it really should be limited by state_id and that would require a custom field type

        // contact info fields
        CRUD::field('contact_name')
            ->label('Contact Name')
            ->type('text')
            ->tab('Contact Information');
        CRUD::field('contact_title')
            ->label('Contact Title')
            ->type('text')
            ->tab('Contact Information');
        CRUD::field('telephone')
            ->label('Telephone')
            ->type('text')
            ->tab('Contact Information');
        CRUD::field('telephone_2')
            ->label('Telephone 2')
            ->type('text')
            ->tab('Contact Information');
        CRUD::field('fax')
            ->label('Fax')
            ->type('text')
            ->tab('Contact Information');
        CRUD::field('email')
            ->label('Email')
            ->type('email')
            ->attributes([
                'autocomplete' => 'off',
            ])
            ->tab('Contact Information');
        CRUD::field('email_2')
            ->label('Email 2')
            ->type('email')
            ->attributes([
                'autocomplete' => 'off',
            ])
            ->tab('Contact Information');
        CRUD::field('web_site')
            ->label('Website')
            ->type('text')
            ->tab('Contact Information');

        // CRUD::group()->tab('Relationships');
        // relationships
        /**
         * name = 'mill_type' caused bad method exception
         * Per docs, for most field types, allegedly "name" should match the DB column name.
         * However, for n-to-n relationship fields, 'name' should be this Model's relationship method for
         * this relationship.
         * I.e., millTypes
         */
        CRUD::field('millTypes')
            ->label('Mill Type')
            ->hint('Hold CTRL to select multiple items')
            ->type('select_multiple')
            ->entity('millTypes')
            ->model('App\Models\MillType')
            ->attribute('name')
            ->multiple(true)
            ->pivot(true)
            ->tab('Relationships');

        /**
         * name = 'wood_species' caused bad method exception
         * Per docs, for most field types, allegedly "name" should match the DB column name.
         * However, for n-to-n relationship fields, 'name' should be this Model's relationship method for
         * this relationship.
         */
        CRUD::field('woodSpecies')
            ->label('Wood Species')
            ->hint('Hold CTRL to select multiple items')
            ->type('select_multiple')
            ->entity('woodSpecies')
            ->model('App\Models\WoodSpecies')
            ->attribute('name')
            ->multiple(true)
            ->pivot(true)
            ->tab('Relationships');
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
     * Set up Excel import operation
     */
    protected function setupImportOperation()
    {
        /**
         * withoutPrimaryKey() causes the import to insert without primary keys
         */
        $this->withoutPrimaryKey();

        /**
         * Interesting.
         * When MapFields is enabled, the validator marks "required" fields as required on the front-end.
         */
        CRUD::setValidation(ImportMillRequest::class);

        $this->disableUserMapping();

        $this->previewData();
        // return;

        // basic info fields
        // match_id is a unique identifier that will be used to link mills to mill edits. It should be generated automatically and not editable by the user.
        /**
         * In fact, let's get rid of it here and just generate it before validating.
         */
        // CRUD::addColumn([
        //     'name' => 'match_id',
        //     'label' => 'Match ID',
        //     'type' => 'text',
        // ]);

        // CRUD::addColumn([
        //     'name' => 'mill_id',
        //     'label' => 'Mill ID',
        //     'type' => 'text',
        // ]);

        CRUD::addColumn([
            'name' => 'mill_name',
            'label' => 'Mill Name',
            'type' => 'text',
        ]); // ;

        CRUD::addColumn([
            'name' => 'latitude',
            'label' => 'Latitude',
            'type' => 'text',
        ]);
        CRUD::addColumn([
            'name' => 'longitude',
            'label' => 'Longitude',
            'type' => 'text',
        ]);

        CRUD::addColumn([
            'name' => 'year',
            'label' => 'Year',
            'type' => 'text',
        ]);

        // physical address fields
        CRUD::addColumn([
            'name' => 'physical_address',
            'label' => 'Physical Address',
            'type' => 'text',
        ]);
        CRUD::addColumn([
            'name' => 'physical_city',
            'label' => 'Physical City',
            'type' => 'text',
        ]);

        CRUD::addColumn([
            'name' => 'county_name',
            'label' => 'County',
            'type' => 'text',
        ]);

        CRUD::addColumn([
            'name' => 'physical_state',
            'label' => 'Physical State',
            'type' => 'text',
        ]);

        // CRUD::addColumn([
        //     'name' => 'state_id',
        //     'label' => 'State',
        //     'type' => 'select',
        //     'entity' => 'state',
        //     'model' => 'App\Models\State',
        //     'attribute' => 'name',
        // ]);

        CRUD::addColumn([
            'name' => 'physical_zip',
            'label' => 'Physical ZIP',
            'type' => 'text',
        ]);

        // omitting county_id for the time being because it really should be limited by state_id and that would require a custom field type

        // mailing address fields
        CRUD::addColumn([
            'name' => 'mailing_address',
            'label' => 'Mailing Address',
            'type' => 'text',
        ]);
        CRUD::addColumn([
            'name' => 'mailing_city',
            'label' => 'Mailing City',
            'type' => 'text',
        ]);

        /**
         * The database still has text columns for all the relationship fields leftover from the original import.
         * E.g., both mills.mailing_state and mills.mailing_state_id columns exist so we can always do a quick import into mills
         * and then update the relationships with the job queue.
         */
        CRUD::addColumn([
            'name' => 'mailing_state',
            'label' => 'Mailing State',
            'type' => 'text',
        ]);

        // CRUD::addColumn([
        //     'name' => 'mailing_state_id',
        //     'label' => 'State',
        //     'type' => 'select',
        //     'entity' => 'mailingState',
        //     'model' => 'App\Models\State',
        //     'attribute' => 'name',
        // ]);

        CRUD::addColumn([
            'name' => 'mailing_zip',
            'label' => 'Mailing ZIP',
            'type' => 'text',
        ]);
        // omitting county_id for the time being because it really should be limited by state_id and that would require a custom field type

        // contact info fields
        CRUD::addColumn([
            'name' => 'telephone',
            'label' => 'Telephone',
            'type' => 'text',
        ]);

        CRUD::addColumn([
            'name' => 'fax',
            'label' => 'Fax',
            'type' => 'text',
        ]);

        CRUD::addColumn([
            'name' => 'type',
            'label' => 'Type',
            'type' => 'text',
        ]);

        CRUD::addColumn([
            'name' => 'species',
            'label' => 'Species',
            'type' => 'text',
        ]);

        /**
         * Email isn't getting saved for whatever reason...
         * I think the issue with email was related to fields that were wrapped in quotes because they contained new lines.
         */
        CRUD::addColumn([
            'name' => 'email',
            'label' => 'Email',
            'type' => 'text',
        ]);

        CRUD::addColumn([
            'name' => 'web_site',
            'label' => 'Web Site',
            'type' => 'text',
        ]);

        CRUD::addColumn([
            'name' => 'size',
            'label' => 'Size',
            'type' => 'text',
        ]);

        CRUD::addColumn([
            'name' => 'modification_date',
            'label' => 'Modification Date',
            'type' => 'text',
        ]);

        // Log::debug('at the bottom of setupImportOperation(), importCrudColumns: ', ['crudColumns' => $this->crud->columns()]);

        /**
         * What if we don't queue the import?
         */
        // $this->queueImport();

        /**
         * Our custom crud import.
         * At present we still need to use it for a successful import.
         * But also at present if we set it, the MapFields view doesn't display.
         */
        $this->setImportHandler(MillsCrudImport::class);
    }

    protected function setupShowOperation()
    {
        $this->autoSetupShowOperation();

        /**
         * Remove our problematic columns then we'll add them back
         */
        CRUD::removeColumns([
            'extended_attributes',
            'status',
            // also remove nonsense columns
            'mill_id',
            'approve_hash',
            'reject_hash',
            'mill_raw_import', // for now
            'submitter_email',
            'submitter_ip',
            'mailing_county',
            'reviewed_at',
            'raw_physical_address',
            'raw_mailing_address',
            'mailing_state',
            'needs_review',
            'year',
            'size',
            // unpopulated relationships
            'mailingCounty',
            'mailing_county_id',
        ]);

        CRUD::column('extended_attributes')
            ->label('Extra')
            ->type('json')
            ->toggle(true);
        CRUD::column('status')
            ->label('Status')
            ->type('enum')
            ->enum_class(PublicationStatus::class);
    }
}
