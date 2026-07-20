@extends('layouts.app')

@section('content')
    <div class="app-content">
        <div class="container-fluid">
            <div class="row justify-content-center">
                <div class="col-xl-8 col-lg-10">
                    <div class="d-flex align-items-center justify-content-between mb-4">
                        <div>
                            <h3 class="mb-1">Thêm học sinh</h3>
                            <p class="text-muted mb-0">Tạo tài khoản mới để học sinh sử dụng hệ thống.</p>
                        </div>
                        <a href="{{ route('admin.students.index') }}" class="btn btn-light">
                            <i data-feather="arrow-left" class="icon-xs me-1"></i> Quay lại
                        </a>
                    </div>

                    @if ($errors->any())
                        <div class="alert alert-danger" role="alert">
                            <div class="fw-semibold mb-1">Vui lòng kiểm tra lại thông tin:</div>
                            <ul class="mb-0 ps-3">
                                @foreach ($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    <div class="card">
                        <div class="card-body p-4">
                            <form action="{{ route('admin.students.store') }}" method="POST">
                                @csrf

                                <div class="mb-3">
                                    <label for="name" class="form-label">Họ và tên <span class="text-danger">*</span></label>
                                    <input type="text" id="name" name="name"
                                        class="form-control @error('name') is-invalid @enderror"
                                        value="{{ old('name') }}" maxlength="191" required autofocus>
                                    @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                </div>

                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label for="email" class="form-label">Email</label>
                                        <input type="email" id="email" name="email"
                                            class="form-control @error('email') is-invalid @enderror"
                                            value="{{ old('email') }}" maxlength="191">
                                        @error('email') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label for="phone" class="form-label">Số điện thoại</label>
                                        <input type="text" id="phone" name="phone"
                                            class="form-control @error('phone') is-invalid @enderror"
                                            value="{{ old('phone') }}" maxlength="30" placeholder="0912345678">
                                        @error('phone') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                    </div>
                                </div>

                                <div class="row align-items-end">
                                    <div class="col-md-6 mb-3">
                                        <label for="password" class="form-label">Mật khẩu</label>
                                        <input type="password" id="password" name="password"
                                            class="form-control @error('password') is-invalid @enderror"
                                            minlength="6" autocomplete="new-password"
                                            placeholder="Để trống để dùng mật khẩu mặc định">
                                        @error('password') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                        <div class="form-text">Tối thiểu 6 ký tự. Nếu để trống, mật khẩu mặc định là <code>password123</code>.</div>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <div class="form-check form-switch py-2">
                                            <input type="hidden" name="is_active" value="0">
                                            <input class="form-check-input" type="checkbox" role="switch" id="is_active"
                                                name="is_active" value="1" @checked(old('is_active', '1') === '1')>
                                            <label class="form-check-label fw-semibold" for="is_active">Cho phép hoạt động ngay</label>
                                        </div>
                                    </div>
                                </div>

                                <div class="d-flex justify-content-end gap-2 border-top pt-4 mt-2">
                                    <a href="{{ route('admin.students.index') }}" class="btn btn-light">Hủy</a>
                                    <button type="submit" class="btn btn-primary">
                                        <i data-feather="save" class="icon-xs me-1"></i> Tạo học sinh
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
