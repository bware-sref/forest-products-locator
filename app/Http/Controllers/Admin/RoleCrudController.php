<?php

namespace App\Http\Controllers\Admin;

use App\Traits\CrudPermissionTrait;
use Backpack\CRUD\app\Http\Controllers\Operations\CreateOperation;
use Backpack\CRUD\app\Http\Controllers\Operations\DeleteOperation;
use Backpack\CRUD\app\Http\Controllers\Operations\ListOperation;
use Backpack\CRUD\app\Http\Controllers\Operations\ShowOperation;
use Backpack\CRUD\app\Http\Controllers\Operations\UpdateOperation;
use Backpack\PermissionManager\app\Http\Controllers\RoleCrudController as BaseRoleCrudController;

class RoleCrudController extends BaseRoleCrudController
{
    use Concerns\LogsRelationChanges;
    //
    // use CreateOperation;
    // use CrudPermissionTrait;
    // use DeleteOperation;
    // use ListOperation;
    // use ShowOperation;
    // use UpdateOperation;
    use CrudPermissionTrait;

    public function setup()
    {
        parent::setup();
        $this->setAccessUsingPermissions(); // checks roles.see / roles.edit
    }

    public function store()
    {
        return $this->logRelationChanges(['permissions'], fn () => parent::store());
    }

    public function update()
    {
        return $this->logRelationChanges(['permissions'], fn () => parent::update());
    }
}
