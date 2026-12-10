<?php

namespace App\Http\Requests\Staff;

/**
 * Reactivating follows the same rules as deactivating: an Admin, on an Employee, never themselves.
 */
class ActivateStaffRequest extends DeactivateStaffRequest {}
