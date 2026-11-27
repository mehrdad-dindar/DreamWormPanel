<?php

namespace App\Http\Controllers;

use App\Jobs\SendBugReportToGitHub;
use App\Models\BugReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BugReportController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'data.input_text' => ['required', 'string', 'max:255'],
            'data.description' => ['required', 'string'],
        ]);

        $bug = BugReport::create([
            'user_id' => auth()->id() ?? 1,
            'title' => $validated['data']['input_text'],
            'description' => $validated['data']['description'],
        ]);

        dispatch(new SendBugReportToGitHub($bug))->onQueue('github issue');

        return response()->json([
            'status' => 'success',
            'message' => "گزارش شما با شناسه #{$bug->id} ثبت شد و بررسی خواهد شد 🙏",
        ]);
    }
}
