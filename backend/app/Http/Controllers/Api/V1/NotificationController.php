<?php

namespace App\Http\Controllers\Api\V1;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\QueryBuilder;
use App\Core\Request;
use App\Core\Response;

class NotificationController extends Controller
{
    private function table()
    {
        return Database::table('notifications');
    }

    public function index(Request $request)
    {
        $userId = Auth::id();
        $qb = QueryBuilder::make($this->table(), null);
        $qb->where('user_id', $userId);

        if ($request->query('unread_only')) {
            $qb->where('is_read', 0);
        }

        $qb->orderBy('created_at', 'desc')->orderBy('id', 'desc');
        $result = $qb->paginate($request->query('page', 1), $request->query('per_page', 20));
        $result['items'] = array_map([$this, 'present'], $result['items']);
        Response::success($result['items'], null, 200, $result['meta']);
    }

    public function unreadCount(Request $request)
    {
        $userId = Auth::id();
        $qb = QueryBuilder::make($this->table(), null);
        $qb->where('user_id', $userId)->where('is_read', 0);
        Response::success(['count' => $qb->count()]);
    }

    public function markRead(Request $request)
    {
        $userId = Auth::id();
        $id = $request->param('id');

        $qb = QueryBuilder::make($this->table(), null);
        $qb->where('id', $id)->where('user_id', $userId);
        $notification = $qb->first();
        if (!$notification) {
            Response::error('اعلان یافت نشد.', 404);
        }

        QueryBuilder::update($this->table(), $id, ['is_read' => 1]);
        Response::success(null, 'اعلان به‌عنوان خوانده‌شده علامت‌گذاری شد.');
    }

    public function markAllRead(Request $request)
    {
        $userId = Auth::id();
        $table = $this->table();
        Database::query("UPDATE `$table` SET is_read = 1 WHERE user_id = :uid AND is_read = 0", ['uid' => $userId]);
        Response::success(null, 'همه اعلان‌ها به‌عنوان خوانده‌شده علامت‌گذاری شدند.');
    }

    private function present(array $n)
    {
        return [
            'id' => (int) $n['id'],
            'title' => $n['title'],
            'message' => $n['message'],
            'type' => $n['type'],
            'is_read' => (bool) $n['is_read'],
            'related_entity_type' => $n['related_entity_type'],
            'related_entity_id' => $n['related_entity_id'] !== null ? (int) $n['related_entity_id'] : null,
            'created_at' => $n['created_at'],
        ];
    }
}
