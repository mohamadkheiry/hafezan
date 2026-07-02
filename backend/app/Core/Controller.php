<?php

namespace App\Core;

abstract class Controller
{
    protected function validate(Request $request, array $rules, array $labels = [])
    {
        $validator = Validator::make($request->all(), $rules, $labels);
        if ($validator->fails()) {
            Response::error('اطلاعات ارسالی نامعتبر است.', 422, $validator->errors());
        }
        return $request->all();
    }

    protected function currentUser()
    {
        return Auth::user();
    }

    protected function requireUser()
    {
        $user = Auth::user();
        if (!$user) {
            Response::error('ابتدا وارد حساب کاربری خود شوید.', 401);
        }
        return $user;
    }

    protected function paginationParams(Request $request)
    {
        return [
            'page' => (int) $request->query('page', 1),
            'per_page' => (int) $request->query('per_page', 20),
        ];
    }
}
