<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminNotification;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class NotificationController extends Controller
{
    public function index(Request $request): View
    {
        $admin = $this->authenticatedAdmin($request);

        $rawFilter = trim((string) $request->query('filter', ''));
        $filter = in_array($rawFilter, ['unread', 'read'], true) ? $rawFilter : '';

        $baseQuery = AdminNotification::query()
            ->where('user_id', $admin->getKey());

        $counts = [
            'all' => (clone $baseQuery)->count(),
            'unread' => (clone $baseQuery)->unread()->count(),
        ];

        $query = (clone $baseQuery)
            ->with([
                'submission:id,reference_number,student_name,class_name',
                'reportVersion:id,version_number',
            ]);

        if ($filter === 'unread') {
            $query->unread();
        } elseif ($filter === 'read') {
            $query->whereNotNull('read_at');
        }

        $notifications = $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return view('admin.notifications.index', [
            'notifications' => $notifications,
            'counts' => $counts,
            'filter' => $filter,
        ]);
    }

    public function markAsRead(Request $request, AdminNotification $notification): RedirectResponse
    {
        $admin = $this->authenticatedAdmin($request);

        abort_unless((int) $notification->user_id === (int) $admin->getKey(), 404);

        if (! $notification->isRead()) {
            $notification->update(['read_at' => now()]);
        }

        $filter = $this->normalizeRedirectFilter($request->input('filter'));

        return redirect()
            ->route('admin.notifications.index', $filter !== '' ? ['filter' => $filter] : [])
            ->with('status', 'Notifikasi ditandai sudah dibaca.');
    }

    public function markAllAsRead(Request $request): RedirectResponse
    {
        $admin = $this->authenticatedAdmin($request);

        $updated = AdminNotification::query()
            ->where('user_id', $admin->getKey())
            ->unread()
            ->update(['read_at' => now()]);

        $filter = $this->normalizeRedirectFilter($request->input('filter'));

        $message = $updated > 0
            ? "{$updated} notifikasi berhasil ditandai sudah dibaca."
            : 'Tidak ada notifikasi baru yang perlu ditandai.';

        return redirect()
            ->route('admin.notifications.index', $filter !== '' ? ['filter' => $filter] : [])
            ->with('status', $message);
    }

    private function authenticatedAdmin(Request $request): User
    {
        $user = $request->user();

        abort_unless($user instanceof User, 403);

        return $user;
    }

    private function normalizeRedirectFilter(mixed $raw): string
    {
        $value = is_string($raw) ? trim($raw) : '';

        return in_array($value, ['unread', 'read'], true) ? $value : '';
    }
}