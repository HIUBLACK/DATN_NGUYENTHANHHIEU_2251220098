<?php

namespace App\Http\Controllers;

use App\Services\AIResumeAnalysisService;
use App\Models\Resume;
use Illuminate\Http\Request;

class AIResumeController extends Controller
{
    /**
     * Yêu cầu phân tích lại; Service kiểm tra chủ sở hữu và trạng thái CV.
     */
    public function retryAnalysis(Request $request, AIResumeAnalysisService $analysis, string $id)
    {
        $analysis->retry($request->user(), $id);
        if ($request->expectsJson()) {
            $resume = Resume::forCandidate($request->user()->id)->where('public_id', $id)->firstOrFail();
            $key = 'cv-'.$resume->public_id.'-'.$resume->current_revision;
            $html = view('Candidate.resume-analysis', [
                'resume' => $resume,
                'analysis' => $resume->currentRevision()->first(),
            ])->render();

            return response()->json(['fragments' => [$key => $html]])->header('Cache-Control', 'private, no-store');
        }

        return redirect()->route('candidate.resumes')
            ->with('notice', 'Đã đưa CV vào hàng đợi phân tích lại.');
    }
}
