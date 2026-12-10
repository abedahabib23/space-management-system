<?php

namespace App\Http\Requests\Staff;

/**
 * The same rule as deactivating: an Admin, on an Employee who isn't themselves.
 */
class DeleteStaffRequest extends DeactivateStaffRequest {}
