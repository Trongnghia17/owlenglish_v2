<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\TestResult;
use App\Models\ExamQuestion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class TestResultController extends Controller
{
    /**
     * Submit test result
     */
    public function submit(Request $request)
    {
        $validated = $request->validate([
            'skill_id' => 'nullable|exists:exam_skills,id',
            'section_id' => 'nullable|exists:exam_sections,id',
            'test_id' => 'nullable|exists:exam_tests,id',
            'answers' => 'required|array',
            'answers.*.question_id' => 'required|exists:exam_questions,id',
            'answers.*.answer_index' => 'nullable|integer|min:0',
            'answers.*.answer' => 'nullable',
            'answers.*.local_question_id' => 'nullable',
            'answers.*.audio_file' => 'nullable|file|mimetypes:audio/mpeg,audio/wav,audio/x-wav,audio/mp4,audio/m4a,audio/x-m4a,audio/aac,audio/ogg,audio/webm,video/webm|max:51200',
            'answers.*.answer_sections' => 'nullable|array',
            'answers.*.answer_sections.*.key' => 'nullable|string|max:80',
            'answers.*.answer_sections.*.label' => 'nullable|string|max:120',
            'answers.*.answer_sections.*.order' => 'nullable|integer|min:1',
            'answers.*.answer_sections.*.answer' => 'nullable|string',
            'all_question_ids' => 'nullable|array',
            'all_question_ids.*' => 'exists:exam_questions,id',
            'time_spent' => 'required|integer|min:0',
            'total_questions' => 'required|integer|min:1',
            'answered_questions' => 'required|integer|min:0',
        ]);

        try {
            DB::beginTransaction();

            // Calculate score
            $correctCount = 0;
            $answersData = [];
            
            // Get all questions (cả câu đã trả lời và chưa trả lời)
            $allQuestionIds = $validated['all_question_ids'] ?? array_column($validated['answers'], 'question_id');
            $questions = ExamQuestion::whereIn('id', $allQuestionIds)
                ->with(['questionGroup.examSection', 'examSection'])
                ->get()
                ->keyBy('id');

            // Tạo map câu trả lời
            $answersMap = [];
            $answerSectionsMap = [];
            $audioFilesMap = [];
            foreach ($validated['answers'] as $answerData) {
                $questionId = $answerData['question_id'];
                $answerIndex = $answerData['answer_index'] ?? null;
                $mapKey = $this->answerMapKey($questionId, $answerIndex);

                $answersMap[$mapKey] = $answerData['answer'] ?? null;
                $answerSectionsMap[$mapKey] = $this->normalizeWritingAnswerSections(
                    $answerData['answer_sections'] ?? []
                );
                $audioFilesMap[$mapKey] = $this->storeSpeakingAudioFile($answerData['audio_file'] ?? null);
            }

            // Group by section (mỗi section là 1 part)
            $questionsBySection = [];
            $questionIdCounts = array_count_values($allQuestionIds);
            $questionOccurrences = [];

            foreach ($allQuestionIds as $questionId) {
                $question = $questions->get($questionId);
                if ($question) {
                    $answerIndex = null;

                    if (($questionIdCounts[$questionId] ?? 0) > 1) {
                        $answerIndex = $questionOccurrences[$questionId] ?? 0;
                        $questionOccurrences[$questionId] = $answerIndex + 1;
                    } elseif (array_key_exists($this->answerMapKey($questionId, 0), $answersMap)) {
                        $answerIndex = 0;
                    }

                    // Lấy section_id từ questionGroup hoặc trực tiếp từ question
                    $sectionId = $question->questionGroup?->exam_section_id ?? $question->exam_section_id;
                    
                    if (!isset($questionsBySection[$sectionId])) {
                        $questionsBySection[$sectionId] = [
                            'section' => $question->questionGroup?->examSection ?? $question->examSection,
                            'questions' => []
                        ];
                    }
                    $questionsBySection[$sectionId]['questions'][] = [
                        'question' => $question,
                        'answer_index' => $answerIndex,
                        'answer' => $answersMap[$this->answerMapKey($questionId, $answerIndex)]
                            ?? $answersMap[$this->answerMapKey($questionId, null)]
                            ?? null,
                        'answer_sections' => $answerSectionsMap[$this->answerMapKey($questionId, $answerIndex)]
                            ?? $answerSectionsMap[$this->answerMapKey($questionId, null)]
                            ?? [],
                        'audio_file' => $audioFilesMap[$this->answerMapKey($questionId, $answerIndex)]
                            ?? $audioFilesMap[$this->answerMapKey($questionId, null)]
                            ?? null,
                    ];
                }
            }

            // Process answers with section-specific numbering
            $partIndex = 1;
            foreach ($questionsBySection as $sectionId => $sectionData) {
                $section = $sectionData['section'];
                $sectionQuestions = $sectionData['questions'];
                
                // Tạo tên Part rõ ràng
                $partName = 'Part ' . $partIndex;
                if ($section && !empty($section->title)) {
                    $partName = $section->title;
                }
                
                foreach ($sectionQuestions as $index => $data) {
                    $question = $data['question'];
                    $userAnswer = $data['answer'];
                    $answerIndex = $data['answer_index'];
                    
                    // Chỉ check đúng/sai nếu có trả lời
                    $isCorrect = false;
                    if ($this->hasAnswerValue($userAnswer)) {
                        $isCorrect = $this->checkAnswer($question, $userAnswer, $answerIndex);
                        $correctCount += $this->getQuestionCredit($question, $userAnswer, $isCorrect);
                    }

                    // Get correct answer from metadata
                    $correctAnswer = $this->getCorrectAnswerText($question, $answerIndex);

                    $answersData[] = [
                        'question_id' => $question->id,
                        'answer_index' => $answerIndex,
                        'question_number' => $index + 1, // Số thứ tự trong section
                        'user_answer' => $userAnswer,
                        'answer_sections' => $data['answer_sections'] ?? [],
                        'audio_path' => $data['audio_file']['path'] ?? null,
                        'audio_url' => $data['audio_file']['url'] ?? null,
                        'audio_original_name' => $data['audio_file']['original_name'] ?? null,
                        'correct_answer' => $correctAnswer,
                        'is_correct' => $isCorrect,
                        'question_span' => max(1, min(3, (int) ($question->question_span ?? 1))),
                        'question_type' => $this->getQuestionType($question),
                        'part' => $partName,
                        'section_id' => $sectionId,
                    ];
                }
                
                $partIndex++;
            }

            // Calculate band score (IELTS style: 0-9)
            $score = $this->calculateBandScore(
                $correctCount,
                $validated['total_questions']
            );

            // Create test result
            $result = TestResult::create([
                'user_id' => auth()->id(),
                'exam_skill_id' => $validated['skill_id'] ?? null,
                'exam_section_id' => $validated['section_id'] ?? null,
                'exam_test_id' => $validated['test_id'] ?? null,
                'total_questions' => $validated['total_questions'],
                'answered_questions' => $validated['answered_questions'],
                'correct_answers' => $correctCount,
                'score' => $score,
                'time_spent' => $validated['time_spent'],
                'status' => 'submitted',
                'answers' => $answersData,
            ]);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Test submitted successfully',
                'data' => [
                    'id' => $result->id,
                    'score' => $result->score,
                    'correct_answers' => $correctCount,
                    'total_questions' => $validated['total_questions'],
                ],
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to submit test: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Save test draft (auto-save)
     */
    public function saveDraft(Request $request)
    {
        $validated = $request->validate([
            'skill_id' => 'nullable|exists:exam_skills,id',
            'section_id' => 'nullable|exists:exam_sections,id',
            'test_id' => 'nullable|exists:exam_tests,id',
            'answers' => 'required|array',
            'answers.*.question_id' => 'required|exists:exam_questions,id',
            'answers.*.answer_index' => 'nullable|integer|min:0',
            'answers.*.answer' => 'required',
            'time_spent' => 'required|integer|min:0',
        ]);

        try {
            // Find existing draft or create new
            $draft = TestResult::where('user_id', auth()->id())
                ->where('status', 'draft')
                ->where(function ($query) use ($validated) {
                    if (isset($validated['skill_id'])) {
                        $query->where('exam_skill_id', $validated['skill_id']);
                    }
                    if (isset($validated['section_id'])) {
                        $query->where('exam_section_id', $validated['section_id']);
                    }
                })
                ->first();

            $answersData = collect($validated['answers'])->map(function ($answer) {
                return [
                    'question_id' => $answer['question_id'],
                    'answer_index' => $answer['answer_index'] ?? null,
                    'user_answer' => $answer['answer'],
                ];
            })->toArray();

            if ($draft) {
                $draft->update([
                    'answers' => $answersData,
                    'time_spent' => $validated['time_spent'],
                    'answered_questions' => count($validated['answers']),
                ]);
            } else {
                $draft = TestResult::create([
                    'user_id' => auth()->id(),
                    'exam_skill_id' => $validated['skill_id'] ?? null,
                    'exam_section_id' => $validated['section_id'] ?? null,
                    'exam_test_id' => $validated['test_id'] ?? null,
                    'answers' => $answersData,
                    'time_spent' => $validated['time_spent'],
                    'answered_questions' => count($validated['answers']),
                    'status' => 'draft',
                ]);
            }

            return response()->json([
                'success' => true,
                'message' => 'Draft saved successfully',
                'data' => ['id' => $draft->id],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to save draft: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get test result by ID
     */
    public function show($id)
    {
        $result = TestResult::with(['skill', 'section.examSkill', 'test', 'user'])
            ->where('user_id', auth()->id())
            ->findOrFail($id);

        if ($this->isWritingResult($result)) {
            $this->attachWritingPrompts($result);
        }

        if ($this->isSpeakingResult($result)) {
            $this->attachSpeakingPrompts($result);
        }

        $this->attachCorrectAnswers($result);
        $this->collapseLegacyShortAnswerResults($result);

        return response()->json([
            'success' => true,
            'data' => $result,
        ]);
    }

    private function isWritingResult(TestResult $result): bool
    {
        $skillType = $result->skill?->skill_type ?? $result->section?->examSkill?->skill_type;

        return strtolower((string) $skillType) === 'writing';
    }

    private function isSpeakingResult(TestResult $result): bool
    {
        $skillType = $result->skill?->skill_type ?? $result->section?->examSkill?->skill_type;

        return strtolower((string) $skillType) === 'speaking';
    }

    private function attachWritingPrompts(TestResult $result): void
    {
        $answers = is_array($result->answers) ? $result->answers : [];
        $questionIds = collect($answers)
            ->pluck('question_id')
            ->filter()
            ->unique()
            ->values();

        if ($questionIds->isEmpty()) {
            return;
        }

        $prompts = ExamQuestion::query()
            ->whereIn('id', $questionIds)
            ->get(['id', 'content', 'feedback', 'hint'])
            ->mapWithKeys(fn (ExamQuestion $question) => [
                $question->id => $this->getWritingPromptHtml($question),
            ]);

        $result->answers = collect($answers)
            ->map(function ($answer) use ($prompts) {
                if (!is_array($answer)) {
                    return $answer;
                }

                $prompt = $prompts->get($answer['question_id'] ?? null) ?: ($answer['prompt'] ?? '');

                if ($prompt !== '') {
                    $answer['prompt'] = $prompt;
                    $answer['prompt_html'] = $prompt;
                }

                return $answer;
            })
            ->all();
    }

    private function getWritingPromptHtml(ExamQuestion $question): string
    {
        return trim((string) ($question->content ?: $question->feedback ?: $question->hint ?: ''));
    }

    private function attachSpeakingPrompts(TestResult $result): void
    {
        $answers = is_array($result->answers) ? $result->answers : [];
        $questionIds = collect($answers)
            ->pluck('question_id')
            ->filter()
            ->unique()
            ->values();

        if ($questionIds->isEmpty()) {
            return;
        }

        $prompts = ExamQuestion::query()
            ->whereIn('id', $questionIds)
            ->get(['id', 'content', 'feedback', 'hint'])
            ->mapWithKeys(fn (ExamQuestion $question) => [
                $question->id => $this->getSpeakingPromptHtml($question),
            ]);

        $result->answers = collect($answers)
            ->map(function ($answer) use ($prompts) {
                if (!is_array($answer)) {
                    return $answer;
                }

                $prompt = $prompts->get($answer['question_id'] ?? null) ?: ($answer['prompt'] ?? '');

                if ($prompt !== '') {
                    $answer['prompt'] = $prompt;
                    $answer['prompt_html'] = $prompt;
                }

                return $answer;
            })
            ->all();
    }

    private function getSpeakingPromptHtml(ExamQuestion $question): string
    {
        return trim((string) ($question->content ?: $question->hint ?: $question->feedback ?: ''));
    }

    private function attachCorrectAnswers(TestResult $result): void
    {
        $answers = is_array($result->answers) ? $result->answers : [];
        $questionIds = collect($answers)
            ->pluck('question_id')
            ->filter()
            ->unique()
            ->values();

        if ($questionIds->isEmpty()) {
            return;
        }

        $questions = ExamQuestion::query()
            ->with('questionGroup')
            ->whereIn('id', $questionIds)
            ->get()
            ->keyBy('id');

        $result->answers = collect($answers)
            ->map(function ($answer) use ($questions) {
                if (!is_array($answer)) {
                    return $answer;
                }

                $question = $questions->get($answer['question_id'] ?? null);

                if ($question) {
                    $answerIndex = isset($answer['answer_index']) && is_numeric($answer['answer_index'])
                        ? (int) $answer['answer_index']
                        : null;
                    $answer['correct_answer'] = $this->getCorrectAnswerText($question, $answerIndex);
                    $answer['question_span'] = max(1, min(3, (int) ($question->question_span ?? 1)));
                    $answer['question_type'] = $this->getQuestionType($question);
                }

                return $answer;
            })
            ->all();
    }

    private function collapseLegacyShortAnswerResults(TestResult $result): void
    {
        $answers = is_array($result->answers) ? $result->answers : [];
        $questionIds = collect($answers)->pluck('question_id')->filter()->unique()->values();

        if ($questionIds->isEmpty()) {
            return;
        }

        $questions = ExamQuestion::query()
            ->with('questionGroup')
            ->whereIn('id', $questionIds)
            ->get()
            ->keyBy('id');

        $normalizedAnswers = collect($answers)
            ->groupBy(fn ($answer) => $answer['question_id'] ?? uniqid('answer_', true))
            ->flatMap(function ($questionAnswers, $questionId) use ($questions) {
                $question = $questions->get($questionId);

                if (!$question || !$this->isShortAnswerQuestion($question) || $questionAnswers->count() === 1) {
                    return $questionAnswers;
                }

                $answer = $questionAnswers->first();
                $userAnswer = $questionAnswers
                    ->pluck('user_answer')
                    ->first(fn ($value) => $this->hasAnswerValue($value));
                $isCorrect = $this->hasAnswerValue($userAnswer)
                    ? $this->checkAnswer($question, $userAnswer)
                    : false;

                $answer['answer_index'] = null;
                $answer['user_answer'] = $userAnswer;
                $answer['correct_answer'] = $this->getCorrectAnswerText($question);
                $answer['is_correct'] = $isCorrect;

                return [$answer];
            })
            ->values();

        $questionNumberByPart = [];
        $normalizedAnswers = $normalizedAnswers->map(function ($answer) use (&$questionNumberByPart) {
            $part = (string) ($answer['part'] ?? 'Part 1');
            $questionNumberByPart[$part] = ($questionNumberByPart[$part] ?? 0) + 1;
            $answer['question_number'] = $questionNumberByPart[$part];
            return $answer;
        });

        $result->answers = $normalizedAnswers->all();

        $totalQuestions = 0;
        $answeredQuestions = 0;
        $correctAnswers = 0;

        foreach ($normalizedAnswers as $answer) {
            $question = $questions->get($answer['question_id'] ?? null);
            if (!$question) {
                continue;
            }

            $span = max(1, min(3, (int) ($question->question_span ?? 1)));
            $userAnswer = $answer['user_answer'] ?? null;
            $isCorrect = $this->hasAnswerValue($userAnswer)
                ? $this->checkAnswer($question, $userAnswer)
                : false;

            $totalQuestions += $span;
            if (is_array($userAnswer)) {
                $answeredQuestions += min($span, count(array_filter($userAnswer, fn ($value) => $this->hasAnswerValue($value))));
            } elseif ($this->hasAnswerValue($userAnswer)) {
                $answeredQuestions += $span;
            }
            $correctAnswers += $this->getQuestionCredit($question, $userAnswer, $isCorrect);
        }

        $result->total_questions = $totalQuestions;
        $result->answered_questions = $answeredQuestions;
        $result->correct_answers = $correctAnswers;
        $result->score = $this->calculateBandScore($correctAnswers, $totalQuestions);
    }

    private function isShortAnswerQuestion(ExamQuestion $question): bool
    {
        return $this->getQuestionType($question) === 'short_answer_questions';
    }

    private function getQuestionType(ExamQuestion $question): ?string
    {
        $metadata = is_string($question->metadata)
            ? json_decode($question->metadata, true)
            : ($question->metadata ?? []);

        return $question->questionGroup?->question_type ?? ($metadata['question_type'] ?? null);
    }

    /**
     * Get user's exam history
     */
    public function history(Request $request)
    {
        $skillType = $request->query('skill_type'); // listening, reading, writing, speaking
        
        $query = TestResult::with(['skill', 'section', 'test'])
            ->where('user_id', auth()->id())
            ->where('status', 'submitted')
            ->orderBy('created_at', 'desc');

        // Filter by skill type if provided
        if ($skillType) {
            $query->whereHas('skill', function ($q) use ($skillType) {
                $q->where('skill_type', $skillType);
            });
        }

        $results = $query->get()->map(function ($result) {
            return [
                'id' => $result->id,
                'title' => $result->test->name ?? $result->skill->name ?? $result->section->title ?? 'Test',
                'section' => ucfirst($result->skill->skill_type ?? 'Reading'),
                'duration' => $this->formatDuration($result->time_spent),
                'date' => $result->created_at->format('Y-m-d'),
                'correct' => $result->correct_answers,
                'wrong' => $result->total_questions - $result->correct_answers - ($result->total_questions - $result->answered_questions),
                'skipped' => $result->total_questions - $result->answered_questions,
                'score' => $result->score,
            ];
        });

        return response()->json([
            'success' => true,
            'data' => $results,
        ]);
    }

    /**
     * Format duration in seconds to HH:MM:SS
     */
    private function formatDuration(int $seconds): string
    {
        $hours = floor($seconds / 3600);
        $minutes = floor(($seconds % 3600) / 60);
        $secs = $seconds % 60;
        
        return sprintf('%02d:%02d:%02d', $hours, $minutes, $secs);
    }

    /**
     * Check if answer is correct
     */
    private function checkAnswer(ExamQuestion $question, $userAnswer, ?int $answerIndex = null): bool
    {
        $rawUserAnswer = $userAnswer;
        $userAnswer = $this->answerToString($userAnswer);
        $fallbackCorrectAnswer = trim(strip_tags((string) ($question->answer_content ?? '')));

        // Get correct answer from metadata
        $metadata = is_string($question->metadata) 
            ? json_decode($question->metadata, true) 
            : $question->metadata;
        
        if (!$metadata || !isset($metadata['answers'])) {
            return $answerIndex === null &&
                $fallbackCorrectAnswer !== '' &&
                strcasecmp($fallbackCorrectAnswer, $userAnswer) === 0;
        }

        if ($this->isMultipleChoiceQuestion($question)) {
            return $this->checkMultipleChoiceAnswer($metadata['answers'], $rawUserAnswer);
        }

        if ($this->isMatchingChoiceQuestion($question)) {
            return $this->checkMatchingChoiceAnswer($metadata['answers'], $rawUserAnswer, $fallbackCorrectAnswer);
        }

        if ($this->isFlowChartCompletionQuestion($question)) {
            $flowCorrectAnswers = $this->getFlowChartCorrectAnswers($metadata['answers']);

            foreach ($flowCorrectAnswers as $correctAnswer) {
                if (strcasecmp($correctAnswer, $userAnswer) === 0) {
                    return true;
                }
            }

            return false;
        }

        // Each sentence/note completion record is one question. Multiple
        // answer rows are accepted alternatives (for example "ten" and "10").
        if ($this->isSentenceCompletionQuestion($question) || $this->isNoteCompletionQuestion($question)) {
            $acceptedAnswers = $this->getAcceptedTextAnswers(
                $metadata['answers'],
                $fallbackCorrectAnswer
            );

            return $acceptedAnswers->contains(
                fn ($acceptedAnswer) => strcasecmp($acceptedAnswer, $userAnswer) === 0
            );
        }

        // Find correct answer(s)
        if ($answerIndex !== null && isset($metadata['answers'][$answerIndex])) {
            $correctAnswer = trim(strip_tags((string) ($metadata['answers'][$answerIndex]['content'] ?? '')));

            return $correctAnswer !== '' && strcasecmp($correctAnswer, $userAnswer) === 0;
        }

        $correctAnswers = collect($metadata['answers'])
            ->filter(fn($ans) => ($ans['is_correct'] ?? 0) == 1 || ($ans['is_correct'] ?? false) === true)
            ->map(function($ans) {
                // Strip HTML tags from answer
                $content = $ans['content'] ?? '';
                $content = strip_tags($content);
                return trim($content);
            })
            ->filter()
            ->toArray();

        if (empty($correctAnswers)) {
            $correctAnswers = collect($metadata['answers'])
                ->map(function($ans) {
                    $content = $ans['content'] ?? '';
                    $content = strip_tags((string) $content);
                    return trim($content);
                })
                ->filter()
                ->toArray();
        }

        if (empty($correctAnswers)) {
            return false;
        }

        // Check if user answer matches any correct answer (case-insensitive)
        foreach ($correctAnswers as $correctAnswer) {
            if (strcasecmp($correctAnswer, $userAnswer) === 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * Get correct answer text from question metadata
     */
    private function getCorrectAnswerText(ExamQuestion $question, ?int $answerIndex = null): string
    {
        $fallbackCorrectAnswer = trim(strip_tags((string) ($question->answer_content ?? '')));

        $metadata = is_string($question->metadata) 
            ? json_decode($question->metadata, true) 
            : $question->metadata;
        
        if (!$metadata || !isset($metadata['answers'])) {
            return $fallbackCorrectAnswer;
        }

        if ($this->isFlowChartCompletionQuestion($question)) {
            $flowCorrectAnswers = $this->getFlowChartCorrectAnswers($metadata['answers']);
            return implode(', ', $flowCorrectAnswers);
        }

        if ($this->isSentenceCompletionQuestion($question) || $this->isNoteCompletionQuestion($question)) {
            $acceptedAnswers = $this->getAcceptedTextAnswers(
                $metadata['answers'],
                $fallbackCorrectAnswer
            );

            return $acceptedAnswers
                ->unique(fn ($answer) => strtolower($answer))
                ->implode(' / ');
        }

        if ($this->isMultipleChoiceQuestion($question)) {
            $correctLetters = $this->getMultipleChoiceCorrectLetters($metadata['answers']);

            if (!empty($correctLetters)) {
                return implode(', ', $correctLetters);
            }
        }

        if ($this->isMatchingChoiceQuestion($question)) {
            // Matching questions are answered with an internal option label (A, B, C...),
            // but the result screen should show the answer content configured by admin.
            $correctContents = $this->getMatchingChoiceCorrectDisplayContents($metadata['answers']);

            if (!empty($correctContents)) {
                return implode(' / ', $correctContents);
            }

            // Keep legacy records usable when their answer options have no content.
            $correctLabels = $this->getMatchingChoiceCorrectLabels($metadata['answers']);

            if (!empty($correctLabels)) {
                return implode(', ', $correctLabels);
            }

            return $fallbackCorrectAnswer;
        }

        if ($answerIndex !== null && isset($metadata['answers'][$answerIndex])) {
            $content = $metadata['answers'][$answerIndex]['content'] ?? '';
            return trim(strip_tags((string) $content));
        }

        $correctAnswers = collect($metadata['answers'])
            ->filter(fn($ans) => ($ans['is_correct'] ?? 0) == 1 || ($ans['is_correct'] ?? false) === true)
            ->map(fn($answer) => trim(strip_tags((string) ($answer['content'] ?? ''))))
            ->filter()
            ->unique(fn($answer) => strtolower($answer))
            ->values();

        if ($correctAnswers->isEmpty()) {
            return $fallbackCorrectAnswer;
        }

        return $correctAnswers->implode(', ');
    }

    private function isMultipleChoiceQuestion(ExamQuestion $question): bool
    {
        $metadata = is_string($question->metadata)
            ? json_decode($question->metadata, true)
            : $question->metadata;

        return ($question->questionGroup?->question_type === 'multiple_choice') ||
            (($metadata['question_type'] ?? null) === 'multiple_choice');
    }

    /**
     * IELTS "Choose TWO/THREE" groups occupy one question number per correct
     * option. Award one mark for every correctly selected option while keeping
     * the stored answer result as fully-correct only when the complete set matches.
     */
    private function getQuestionCredit(ExamQuestion $question, $userAnswer, bool $isCorrect): int
    {
        $metadata = is_string($question->metadata)
            ? json_decode($question->metadata, true)
            : ($question->metadata ?? []);

        $questionSpan = max(1, min(3, (int) ($question->question_span ?? 1)));

        if (!$this->isMultipleChoiceQuestion($question) || $questionSpan === 1) {
            return $isCorrect ? 1 : 0;
        }

        $correctLetters = $this->normalizeChoiceTokens(
            $this->getMultipleChoiceCorrectLetters($metadata['answers'] ?? [])
        );
        $selectedLetters = $this->normalizeChoiceTokens($userAnswer);

        return min($questionSpan, count(array_intersect($selectedLetters, $correctLetters)));
    }

    private function isMatchingChoiceQuestion(ExamQuestion $question): bool
    {
        $metadata = is_string($question->metadata)
            ? json_decode($question->metadata, true)
            : $question->metadata;

        $questionType = $question->questionGroup?->question_type ?? ($metadata['question_type'] ?? null);

        return in_array($questionType, [
            'matching',
            'matching_information',
            'matching_headings',
            'matching_features',
            'matching_sentence_endings',
        ], true);
    }

    private function isSentenceCompletionQuestion(ExamQuestion $question): bool
    {
        $metadata = is_string($question->metadata)
            ? json_decode($question->metadata, true)
            : $question->metadata;

        return ($question->questionGroup?->question_type === 'sentence_completion') ||
            (($metadata['question_type'] ?? null) === 'sentence_completion');
    }

    private function isNoteCompletionQuestion(ExamQuestion $question): bool
    {
        $metadata = is_string($question->metadata)
            ? json_decode($question->metadata, true)
            : $question->metadata;

        return ($question->questionGroup?->question_type === 'note_completion') ||
            (($metadata['question_type'] ?? null) === 'note_completion');
    }

    private function getAcceptedTextAnswers(array $answers, string $fallbackCorrectAnswer = '')
    {
        $markedCorrectAnswers = collect($answers)
            ->filter(fn ($answer) => ($answer['is_correct'] ?? 0) == 1 || ($answer['is_correct'] ?? false) === true);

        $acceptedAnswers = ($markedCorrectAnswers->isNotEmpty() ? $markedCorrectAnswers : collect($answers))
            ->map(fn ($answer) => trim(strip_tags((string) ($answer['content'] ?? ''))))
            ->filter()
            ->values();

        if ($fallbackCorrectAnswer !== '') {
            $acceptedAnswers->push($fallbackCorrectAnswer);
        }

        return $acceptedAnswers
            ->unique(fn ($answer) => strtolower($answer))
            ->values();
    }

    private function checkMatchingChoiceAnswer(array $answers, $userAnswer, string $fallbackCorrectAnswer = ''): bool
    {
        $selectedLabels = $this->normalizeChoiceTokens($userAnswer);
        $correctLabels = $this->normalizeChoiceTokens($this->getMatchingChoiceCorrectLabels($answers));

        if (!empty($selectedLabels) && !empty($correctLabels) && $this->sameAnswerSet($selectedLabels, $correctLabels)) {
            return true;
        }

        if ($fallbackCorrectAnswer !== '' && strcasecmp($fallbackCorrectAnswer, $this->answerToString($userAnswer)) === 0) {
            return true;
        }

        $selectedContents = $this->normalizeChoiceContentTokens($userAnswer);
        $correctContents = $this->getMatchingChoiceCorrectContents($answers);

        return !empty($selectedContents) && !empty($correctContents) && $this->sameAnswerSet($selectedContents, $correctContents);
    }

    private function getMatchingChoiceCorrectLabels(array $answers): array
    {
        $labels = [];

        foreach ($answers as $index => $answer) {
            $isCorrect = ($answer['is_correct'] ?? 0) == 1 || ($answer['is_correct'] ?? false) === true;

            if (!$isCorrect && count($answers) !== 1) {
                continue;
            }

            $label = trim((string) ($answer['letter'] ?? $answer['label'] ?? chr(65 + $index)));

            if ($label !== '') {
                $labels[] = $label;
            }
        }

        return array_values(array_unique($labels));
    }

    private function getMatchingChoiceCorrectContents(array $answers): array
    {
        $contents = [];

        foreach ($answers as $answer) {
            $isCorrect = ($answer['is_correct'] ?? 0) == 1 || ($answer['is_correct'] ?? false) === true;

            if (!$isCorrect && count($answers) !== 1) {
                continue;
            }

            $content = trim(strip_tags((string) ($answer['content'] ?? '')));

            if ($content !== '') {
                $contents[] = strtolower($content);
            }
        }

        return array_values(array_unique($contents));
    }

    private function getMatchingChoiceCorrectDisplayContents(array $answers): array
    {
        $contents = [];

        foreach ($answers as $answer) {
            $isCorrect = ($answer['is_correct'] ?? 0) == 1 || ($answer['is_correct'] ?? false) === true;

            if (!$isCorrect && count($answers) !== 1) {
                continue;
            }

            $content = trim(strip_tags((string) ($answer['content'] ?? '')));

            if ($content !== '') {
                $contents[strtolower($content)] = $content;
            }
        }

        return array_values($contents);
    }

    private function checkMultipleChoiceAnswer(array $answers, $userAnswer): bool
    {
        $selectedLetters = $this->normalizeChoiceTokens($userAnswer);
        $correctLetters = $this->getMultipleChoiceCorrectLetters($answers);

        if (!empty($correctLetters) && $this->sameAnswerSet($selectedLetters, $correctLetters)) {
            return true;
        }

        $selectedContents = $this->normalizeChoiceContentTokens($userAnswer);
        $correctContents = $this->getMultipleChoiceCorrectContents($answers);

        return !empty($correctContents) && $this->sameAnswerSet($selectedContents, $correctContents);
    }

    private function getMultipleChoiceCorrectLetters(array $answers): array
    {
        $correctLetters = [];

        foreach ($answers as $index => $answer) {
            $isCorrect = ($answer['is_correct'] ?? 0) == 1 || ($answer['is_correct'] ?? false) === true;

            if ($isCorrect) {
                $correctLetters[] = chr(65 + $index);
            }
        }

        return array_values(array_unique($correctLetters));
    }

    private function getMultipleChoiceCorrectContents(array $answers): array
    {
        $correctContents = [];

        foreach ($answers as $answer) {
            $isCorrect = ($answer['is_correct'] ?? 0) == 1 || ($answer['is_correct'] ?? false) === true;

            if (!$isCorrect) {
                continue;
            }

            $content = trim(strip_tags((string) ($answer['content'] ?? '')));

            if ($content !== '') {
                $correctContents[] = strtolower($content);
            }
        }

        return array_values(array_unique($correctContents));
    }

    private function normalizeChoiceTokens($answer): array
    {
        $tokens = $this->answerToTokens($answer);

        if (empty($tokens)) {
            return [];
        }

        $normalized = array_map(
            fn($token) => strtoupper(trim(strip_tags((string) $token))),
            $tokens
        );

        return array_values(array_unique(array_filter($normalized)));
    }

    private function normalizeChoiceContentTokens($answer): array
    {
        $tokens = $this->answerToTokens($answer);

        if (empty($tokens)) {
            return [];
        }

        $normalized = array_map(
            fn($token) => strtolower(trim(strip_tags((string) $token))),
            $tokens
        );

        return array_values(array_unique(array_filter($normalized)));
    }

    private function sameAnswerSet(array $left, array $right): bool
    {
        sort($left);
        sort($right);

        return $left === $right;
    }

    private function hasAnswerValue($answer): bool
    {
        if (is_array($answer)) {
            foreach ($answer as $value) {
                if ($this->hasAnswerValue($value)) {
                    return true;
                }
            }

            return false;
        }

        return trim(strip_tags((string) $answer)) !== '';
    }

    private function storeSpeakingAudioFile($file): ?array
    {
        if (!$file || !is_object($file) || !method_exists($file, 'store')) {
            return null;
        }

        $path = $file->store('speaking-submissions/' . auth()->id(), 'public');

        return [
            'path' => $path,
            'url' => Storage::disk('public')->url($path),
            'original_name' => method_exists($file, 'getClientOriginalName')
                ? $file->getClientOriginalName()
                : basename($path),
        ];
    }

    private function normalizeWritingAnswerSections(array $sections): array
    {
        return collect($sections)
            ->map(fn ($section, $index) => [
                'key' => trim((string) ($section['key'] ?? '')),
                'label' => trim((string) ($section['label'] ?? '')),
                'order' => (int) ($section['order'] ?? ($index + 1)),
                'answer' => trim((string) ($section['answer'] ?? '')),
            ])
            ->filter(fn ($section) => $section['key'] !== '' || $section['label'] !== '' || $section['answer'] !== '')
            ->values()
            ->all();
    }

    private function answerToString($answer): string
    {
        return implode(', ', $this->answerToTokens($answer));
    }

    private function answerToTokens($answer): array
    {
        if (is_array($answer)) {
            $tokens = [];

            foreach ($answer as $value) {
                $tokens = array_merge($tokens, $this->answerToTokens($value));
            }

            return $tokens;
        }

        $tokens = preg_split('/[,;]+/', (string) $answer);

        if ($tokens === false) {
            return [];
        }

        return $tokens;
    }

    private function isFlowChartCompletionQuestion(ExamQuestion $question): bool
    {
        $metadata = is_string($question->metadata)
            ? json_decode($question->metadata, true)
            : $question->metadata;

        return ($question->questionGroup?->question_type === 'flow_chart_completion') ||
            (($metadata['question_type'] ?? null) === 'flow_chart_completion');
    }

    private function getFlowChartCorrectAnswers(array $answers): array
    {
        $correctAnswers = [];

        foreach ($answers as $answer) {
            $isCorrect = ($answer['is_correct'] ?? 0) == 1 || ($answer['is_correct'] ?? false) === true;

            if (!$isCorrect) {
                continue;
            }

            $content = trim(strip_tags((string) ($answer['content'] ?? '')));
            if ($content !== '') {
                $correctAnswers[] = $content;
            }
        }

        if (empty($correctAnswers) && count($answers) === 1) {
            $content = trim(strip_tags((string) ($answers[0]['content'] ?? '')));

            if ($content !== '') {
                $correctAnswers[] = $content;
            }
        }

        return array_values(array_unique(array_filter($correctAnswers)));
    }

    /**
     * Calculate IELTS band score based on correct answers
     */
    private function calculateBandScore(int $correct, int $total): float
    {
        if ($total === 0) return 0;

        $percentage = ($correct / $total) * 100;

        // IELTS Reading band score conversion (approximate)
        if ($percentage >= 90) return 9.0;
        if ($percentage >= 85) return 8.5;
        if ($percentage >= 80) return 8.0;
        if ($percentage >= 75) return 7.5;
        if ($percentage >= 70) return 7.0;
        if ($percentage >= 65) return 6.5;
        if ($percentage >= 60) return 6.0;
        if ($percentage >= 55) return 5.5;
        if ($percentage >= 50) return 5.0;
        if ($percentage >= 45) return 4.5;
        if ($percentage >= 40) return 4.0;
        if ($percentage >= 35) return 3.5;
        if ($percentage >= 30) return 3.0;
        
        return 2.5;
    }

    private function answerMapKey(int|string $questionId, ?int $answerIndex): string
    {
        return $questionId . ':' . ($answerIndex ?? 'default');
    }
}
