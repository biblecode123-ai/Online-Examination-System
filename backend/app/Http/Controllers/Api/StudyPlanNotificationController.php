<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\StudyPlanNotificationResource;
use App\Models\StudyPlanNotification;
use Illuminate\Http\Request;

class StudyPlanNotificationController extends Controller
{
    /**
     * Get notifications for authenticated user.
     */
    public function index(Request $request)
    {
        $query = StudyPlanNotification::where('user_id', auth()->id() ?? 1)
            ->with(['studyPlan', 'studyPlanTask'])
            ->latest();

        // Apply filters
        if ($request->has('unread')) {
            $query->where('is_read', !$request->boolean('unread'));
        }

        if ($request->has('type')) {
            $query->where('type', $request->input('type'));
        }

        $notifications = $query->paginate(20);

        return response()->json([
            'success' => true,
            'data' => StudyPlanNotificationResource::collection($notifications),
            'meta' => [
                'current_page' => $notifications->currentPage(),
                'per_page' => $notifications->perPage(),
                'total' => $notifications->total(),
                'last_page' => $notifications->lastPage(),
            ],
        ]);
    }

    /**
     * Mark notification as read.
     */
    public function markRead($id)
    {
        $notification = StudyPlanNotification::findOrFail($id);

        if ($notification->user_id !== (auth()->id() ?? 1)) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $notification->update(['is_read' => true]);

        return response()->json([
            'success' => true,
            'message' => 'Notification marked as read',
            'data' => new StudyPlanNotificationResource($notification),
        ]);
    }
}
