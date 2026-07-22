
            <div class="row">
                <div class="col-12">
                    <div id="quiz-info" class="card mb-4">
                        <div class="card-body">
                            <!-- Name -->
                            <div class="mb-3">
                                <label for="name" class="form-label">Quiz Title <span
                                        class="text-danger">*</span></label>
                                <input type="text" class="form-control @error('name') is-invalid @enderror"
                                    id="name" name="name" value="{{ old('name', $skill->name) }}"
                                    placeholder="Enter quiz title" required>
                                @error('name')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>

                            <!-- Description -->
                            <div class="mb-3">
                                <label for="description" class="form-label">Quiz Description</label>
                                <textarea class="form-control @error('description') is-invalid @enderror" id="description" name="description"
                                    rows="3" placeholder="Enter quiz description ">{{ old('description', $skill->description) }}</textarea>
                                @error('description')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>

                            <!-- Image -->
                            <div class="mb-3">
                                <label for="image" class="form-label">Hình ảnh</label>
                                <input type="file" class="form-control @error('image') is-invalid @enderror"
                                    id="image" name="image" accept="image/*">
                                <small class="form-text text-muted">Chấp nhận: JPG, PNG, GIF. Tối đa: 2MB</small>
                                @error('image')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror

                                <!-- Current Image -->
                                @if ($skill->image)
                                    <div class="mt-2">
                                        <label class="form-label">Hình ảnh hiện tại:</label>
                                        <div id="currentImage">
                                            <img src="{{ asset('storage/' . $skill->image) }}" alt="Current image"
                                                class="img-thumbnail" style="max-width: 200px; max-height: 200px;">
                                            <div class="mt-1">
                                                <small class="text-muted">{{ basename($skill->image) }}</small>
                                            </div>
                                        </div>
                                    </div>
                                @endif

                                <!-- Image Preview -->
                                <div id="imagePreview" class="mt-2" style="display: none;">
                                    <label class="form-label">Xem trước hình mới:</label>
                                    <div>
                                        <img src="" alt="Preview" class="img-thumbnail"
                                            style="max-width: 200px; max-height: 200px;">
                                    </div>
                                </div>
                            </div>

                            @if ($skill->isListening())
                                <!-- Shared Audio File -->
                                <div class="mb-3">
                                    <label for="audio_file" class="form-label">Audio File dùng chung</label>
                                    <input type="file" class="form-control @error('audio_file') is-invalid @enderror"
                                        id="audio_file" name="audio_file" accept="audio/*">
                                    <small class="form-text text-muted">
                                        Một file nghe áp dụng cho toàn bộ sections của quiz Listening này.
                                    </small>
                                    @error('audio_file')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror

                                    @if ($skill->audio_file)
                                        @php
                                            $skillAudioPath = preg_replace('#^/?storage/#', '', $skill->audio_file);
                                            $skillAudioUrl = url(
                                                '/api/public/media/' .
                                                    collect(explode('/', ltrim($skillAudioPath, '/')))
                                                        ->map(fn($segment) => rawurlencode($segment))
                                                        ->implode('/'),
                                            );
                                        @endphp
                                        <div class="mt-2">
                                            <label class="form-label">Audio hiện tại:</label>
                                            <div>
                                                <small class="text-muted">{{ basename($skill->audio_file) }}</small>
                                                <audio controls class="w-100 mt-1">
                                                    <source src="{{ $skillAudioUrl }}">
                                                </audio>
                                            </div>
                                        </div>
                                    @endif
                                </div>
                            @endif

                            <!-- Time Limit -->
                            <div class="mb-3">
                                <label for="time_limit" class="form-label">Time Limit (phút) <span
                                        class="text-danger">*</span></label>
                                <input type="number" class="form-control @error('time_limit') is-invalid @enderror"
                                    id="time_limit" name="time_limit"
                                    value="{{ old('time_limit', $skill->time_limit) }}" min="1"
                                    placeholder="Nhập thời gian (phút)" required>
                                <small class="form-text text-muted">Thời gian làm bài tính theo phút</small>
                                @error('time_limit')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>

                            <!-- Skill Type -->
                            <div class="mb-3">
                                <label for="skill_type" class="form-label">Quiz Preset <span
                                        class="text-danger">*</span></label>
                                <select class="form-select @error('skill_type') is-invalid @enderror" id="skill_type"
                                    name="skill_type" required disabled>
                                    <option value="">Quiz Preset</option>
                                    <option value="reading"
                                        {{ old('skill_type', $skill->skill_type) == 'reading' ? 'selected' : '' }}>
                                        Reading (Đọc)
                                    </option>
                                    <option value="writing"
                                        {{ old('skill_type', $skill->skill_type) == 'writing' ? 'selected' : '' }}>
                                        Writing (Viết)
                                    </option>
                                    <option value="listening"
                                        {{ old('skill_type', $skill->skill_type) == 'listening' ? 'selected' : '' }}>
                                        Listening (Nghe)
                                    </option>
                                    <option value="speaking"
                                        {{ old('skill_type', $skill->skill_type) == 'speaking' ? 'selected' : '' }}>
                                        Speaking (Nói)
                                    </option>
                                </select>
                                <input type="hidden" name="skill_type" value="{{ $skill->skill_type }}">
                                @error('skill_type')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>

                            <!-- Is Active -->
                            <div class="mb-3">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" id="is_active" name="is_active"
                                        value="1" {{ old('is_active', $skill->is_active) ? 'checked' : '' }}>
                                    <label class="form-check-label" for="is_active">
                                        Visible outside syllabus
                                    </label>
                                </div>
                            </div>

                            <!-- Is Online -->
                            <div class="mb-3">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" id="is_online" name="is_online"
                                        value="1" {{ old('is_online', $skill->is_online) ? 'checked' : '' }}>
                                    <label class="form-check-label" for="is_online">
                                        Online Mode
                                    </label>
                                </div>
                            </div>

                            <!-- Exam Selection -->
                            <div class="mb-3">
                                <label for="exam_id" class="form-label">Quiz Collection <span
                                        class="text-danger">*</span></label>
                                <select class="form-select @error('exam_id') is-invalid @enderror" id="exam_id"
                                    name="exam_id" required>
                                    <option value="">Quiz Collection</option>
                                    @foreach ($exams as $exam)
                                        <option value="{{ $exam->id }}"
                                            {{ old('exam_id', $skill->examTest->exam_id) == $exam->id ? 'selected' : '' }}>
                                            {{ $exam->name }} ({{ strtoupper($exam->type) }})
                                        </option>
                                    @endforeach
                                </select>
                                @error('exam_id')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>

                            <!-- Test Selection -->
                            <div class="mb-3">
                                <label for="exam_test_id" class="form-label">Quiz Group <span
                                        class="text-danger">*</span></label>
                                <select class="form-select @error('exam_test_id') is-invalid @enderror"
                                    id="exam_test_id" name="exam_test_id" required>
                                    <option value="">-- Please select Quiz Collection first --</option>
                                </select>
                                @error('exam_test_id')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>
                    </div>
                </div>
