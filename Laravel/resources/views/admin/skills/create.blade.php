@extends('layouts.app')

@push('styles')
    <style>
        .ck-editor__editable h1.ck-placeholder[data-placeholder="Type your title"],
        .ck-heading-dropdown,
        .ck-font-size-dropdown,
        .ck-font-family-dropdown,
        .ck-toolbar [aria-label="Choose heading"],
        .ck-toolbar [aria-label="Heading"],
        .ck-toolbar [aria-label="Font Size"],
        .ck-toolbar [aria-label="Font Family"],
        .ck-toolbar [aria-label="Font Color"],
        .ck-toolbar [aria-label="Font Background Color"],
        .ql-header {
            display: none !important;
        }

        .ck-toolbar .ck-dropdown:has([aria-label="Choose heading"]),
        .ck-toolbar .ck-dropdown:has([aria-label="Heading"]),
        .ck-toolbar .ck-dropdown:has([aria-label="Font Size"]),
        .ck-toolbar .ck-dropdown:has([aria-label="Font Family"]),
        .ck-toolbar .ck-dropdown:has([aria-label="Font Color"]),
        .ck-toolbar .ck-dropdown:has([aria-label="Font Background Color"]) {
            display: none !important;
        }
    </style>
@endpush

@section('content')
    <div class="container-fluid p-4">
        <!-- Header -->
        <div class="row mb-4">
            <div class="col-lg-12">
                <div class="border-bottom pb-3 mb-3 d-flex justify-content-between align-items-center">
                    <div>
                        <h1 class="mb-1 h2 fw-bold">Quiz Builder</h1>
                    </div>
                    <div class="d-flex gap-2">
                        <a href="{{ route('admin.skills.index') }}" class="btn btn-secondary">
                            <i class="bi bi-arrow-left me-2"></i>Quay lại
                        </a>
                        <button type="submit" form="skillForm" class="btn btn-primary">
                            <i class="bi bi-save me-2"></i>Tạo
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Form -->
        <div class="row">
            <div class="col-12">
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0">Quiz Builder</h5>
                    </div>
                    <div class="card-body">
                        <form action="{{ route('admin.skills.store') }}" method="POST" id="skillForm" enctype="multipart/form-data">
                            @csrf

                            <div class="alert alert-info">
                                Sau khi tạo Quiz, hệ thống sẽ chuyển sang màn hình Question Builder để thêm Section,
                                Question và chọn Mặc định / Choose TWO / Choose THREE cho Reading hoặc Listening.
                            </div>

                            <!-- Name -->
                            <div class="mb-3">
                                <label for="name" class="form-label">Quiz Title <span class="text-danger">*</span></label>
                                <input type="text" class="form-control @error('name') is-invalid @enderror" id="name"
                                    name="name" value="{{ old('name') }}" placeholder="Enter quiz title" required>
                                @error('name')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                            <!-- Description -->
                            <div class="mb-3">
                                <label for="description" class="form-label">Quiz Description</label>
                                <textarea class="form-control @error('description') is-invalid @enderror" id="description"
                                    name="description" rows="3"
                                    placeholder="Enter quiz description ">{{ old('description') }}</textarea>
                                @error('description')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                            <!-- Image -->
                            <div class="mb-3">
                                <label for="image" class="form-label">Hình ảnh</label>
                                <input type="file" class="form-control @error('image') is-invalid @enderror" id="image"
                                    name="image" accept="image/*">
                                <small class="form-text text-muted">Chấp nhận: JPG, PNG, GIF. Tối đa: 2MB</small>
                                @error('image')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                                <div id="imagePreview" class="mt-2" style="display: none;">
                                    <img src="" alt="Preview" class="img-thumbnail" style="max-width: 200px; max-height: 200px;">
                                </div>
                            </div>
                            <!-- Shared Audio File -->
                            <div class="mb-3" id="sharedAudioField"
                                style="display: {{ old('skill_type') === 'listening' ? 'block' : 'none' }};">
                                <label for="audio_file" class="form-label">Audio File dùng chung</label>
                                <input type="file"
                                    class="form-control @error('audio_file') is-invalid @enderror"
                                    id="audio_file"
                                    name="audio_file"
                                    accept="audio/*">
                                <small class="form-text text-muted">
                                    Một file nghe áp dụng cho toàn bộ sections của quiz Listening này.
                                </small>
                                @error('audio_file')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                            <!-- Time Limit -->
                            <div class="mb-3">
                                <label for="time_limit" class="form-label">Time Limit (phút) <span
                                        class="text-danger">*</span></label>
                                <input type="number" class="form-control @error('time_limit') is-invalid @enderror"
                                    id="time_limit" name="time_limit" value="{{ old('time_limit') }}" min="1"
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
                                    name="skill_type" required>
                                    <option value="">Quiz Preset</option>
                                    <option value="reading" {{ old('skill_type') == 'reading' ? 'selected' : '' }}>
                                        Reading (Đọc)
                                    </option>
                                    <option value="writing" {{ old('skill_type') == 'writing' ? 'selected' : '' }}>
                                        Writing (Viết)
                                    </option>
                                    <option value="listening" {{ old('skill_type') == 'listening' ? 'selected' : '' }}>
                                        Listening (Nghe)
                                    </option>
                                    <option value="speaking" {{ old('skill_type') == 'speaking' ? 'selected' : '' }}>
                                        Speaking (Nói)
                                    </option>
                                </select>
                                @error('skill_type')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                             <!-- Is Active -->
                            <div class="mb-3">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" id="is_active" name="is_active"
                                        value="1" {{ old('is_active', 1) ? 'checked' : '' }}>
                                    <label class="form-check-label" for="is_active">
                                       Visible outside syllabus
                                    </label>
                                </div>
                            </div>
                            <!-- Is Online -->
                            <div class="mb-3">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" id="is_online" name="is_online"
                                        value="1" {{ old('is_online', 0) ? 'checked' : '' }}>
                                    <label class="form-check-label" for="is_online">
                                       Online Mode
                                    </label>
                                </div>
                            </div>
                            <!-- Exam Selection -->
                            <div class="mb-3">
                                <label for="exam_id" class="form-label">Quiz Collection <span class="text-danger">*</span></label>
                                <select class="form-select @error('exam_id') is-invalid @enderror" id="exam_id"
                                    name="exam_id" required>
                                    <option value="">Quiz Collection</option>
                                    @foreach($exams as $exam)
                                        <option value="{{ $exam->id }}" {{ old('exam_id') == $exam->id ? 'selected' : '' }}>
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
                                <select class="form-select @error('exam_test_id') is-invalid @enderror" id="exam_test_id"
                                    name="exam_test_id" required disabled>
                                    <option value="">-- Please select Quiz Collection first --</option>
                                </select>
                                @error('exam_test_id')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>

                    

                            <!-- Submit -->
                            <div class="d-flex gap-2">
                                <button type="submit" class="btn btn-primary">
                                    <i class="bi bi-save me-2"></i>Tạo 
                                </button>
                                <a href="{{ route('admin.skills.index') }}" class="btn btn-secondary">Hủy</a>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

           
        </div>
    </div>

    @push('scripts')
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                const examSelect = document.getElementById('exam_id');
                const testSelect = document.getElementById('exam_test_id');
                const skillTypeSelect = document.getElementById('skill_type');
                const sharedAudioField = document.getElementById('sharedAudioField');
                
                // Image preview
                const imageInput = document.getElementById('image');
                const imagePreview = document.getElementById('imagePreview');
                
                imageInput.addEventListener('change', function(e) {
                    const file = e.target.files[0];
                    if (file) {
                        const reader = new FileReader();
                        reader.onload = function(e) {
                            imagePreview.querySelector('img').src = e.target.result;
                            imagePreview.style.display = 'block';
                        };
                        reader.readAsDataURL(file);
                    } else {
                        imagePreview.style.display = 'none';
                    }
                });

                function toggleSharedAudioField() {
                    sharedAudioField.style.display = skillTypeSelect.value === 'listening' ? 'block' : 'none';
                }

                skillTypeSelect.addEventListener('change', toggleSharedAudioField);
                toggleSharedAudioField();

                // Load tests when exam changes
                examSelect.addEventListener('change', function () {
                    const examId = this.value;

                    // Reset test select
                    testSelect.innerHTML = '<option value="">-- Đang tải... --</option>';
                    testSelect.disabled = true;

                    if (!examId) {
                        testSelect.innerHTML = '<option value="">-- Vui lòng chọn Quiz Collection trước --</option>';
                        return;
                    }

                    // Get tests for selected exam
                    const exams = @json($exams);
                    const selectedExam = exams.find(exam => exam.id == examId);

                    if (selectedExam && selectedExam.tests) {
                        testSelect.innerHTML = '<option value="">  Chọn Quiz Group </option>';
                        selectedExam.tests.forEach(test => {
                            const option = document.createElement('option');
                            option.value = test.id;
                            option.textContent = test.name;
                            testSelect.appendChild(option);
                        });
                        testSelect.disabled = false;
                    } else {
                        testSelect.innerHTML = '<option value="">-- Không có test nào --</option>';
                    }
                });

                // Restore selected values if validation fails
                @if(old('exam_id'))
                    examSelect.value = "{{ old('exam_id') }}";
                    examSelect.dispatchEvent(new Event('change'));

                    setTimeout(function () {
                        @if(old('exam_test_id'))
                            testSelect.value = "{{ old('exam_test_id') }}";
                        @endif
                                }, 100);
                @endif
                });
        </script>
    @endpush
@endsection
