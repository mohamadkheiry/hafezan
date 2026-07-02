<?php

namespace App\Http\Controllers\Api\V1;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;

class RoleController extends Controller
{
    /** فهرست نقش‌های ثابت سیستم (برای فرم‌های تخصیص نقش در پنل مدیریت) */
    public function index(Request $request)
    {
        $rolesTable = Database::table('roles');
        Response::success(Database::fetchAll("SELECT * FROM `$rolesTable` ORDER BY id ASC"));
    }
}
