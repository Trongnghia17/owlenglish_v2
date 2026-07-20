@extends('layouts.app')

@section('content')
    <div class="app-content">
        <div class="container-fluid">
            <div class="mb-5">
                <h3 class="mb-1">Quản lý học sinh</h3>
                <p class="text-muted mb-0">Theo dõi, tìm kiếm và quản lý trạng thái tài khoản học sinh.</p>
            </div>

            @php
                $studentStats = [
                    ['label' => 'Tổng học sinh', 'value' => $statistics->total ?? 0, 'color' => 'primary', 'icon' => 'users'],
                    ['label' => 'Đang hoạt động', 'value' => $statistics->active ?? 0, 'color' => 'success', 'icon' => 'user-check'],
                    ['label' => 'Đã tắt', 'value' => $statistics->inactive ?? 0, 'color' => 'danger', 'icon' => 'user-x'],
                    ['label' => 'Mới trong tháng', 'value' => $statistics->new_this_month ?? 0, 'color' => 'info', 'icon' => 'user-plus'],
                ];
            @endphp

            <div class="row g-3 mb-4">
                @foreach ($studentStats as $item)
                    <div class="col-xl-3 col-md-6">
                        <div class="card h-100">
                            <div class="card-body d-flex align-items-center justify-content-between">
                                <div>
                                    <div class="text-muted mb-1">{{ $item['label'] }}</div>
                                    <h2 class="mb-0">{{ number_format((int) $item['value']) }}</h2>
                                </div>
                                <span class="avatar avatar-md rounded-circle bg-{{ $item['color'] }} text-white d-flex align-items-center justify-content-center">
                                    <i data-feather="{{ $item['icon'] }}" class="icon-sm"></i>
                                </span>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="card mb-4">
                <div class="card-header">
                    <div class="row g-3 align-items-center justify-content-between">
                        <div class="col-auto">
                            <a class="btn btn-primary" href="{{ route('admin.students.create') }}">
                                <i data-feather="plus" class="icon-xs me-1"></i> Thêm học sinh
                            </a>
                        </div>
                        <div class="col-xl-9">
                            <form action="{{ route('admin.students.index') }}" method="GET" class="row g-2 justify-content-end">
                                <div class="col-lg-5">
                                    <input type="search" name="q" value="{{ $q }}" class="form-control"
                                        placeholder="Tìm theo tên, email, số điện thoại">
                                </div>
                                <div class="col-lg-3">
                                    <select name="status" class="form-select" aria-label="Lọc trạng thái">
                                        <option value="all" @selected($status === 'all')>Tất cả trạng thái</option>
                                        <option value="active" @selected($status === 'active')>Đang hoạt động</option>
                                        <option value="inactive" @selected($status === 'inactive')>Đã tắt</option>
                                    </select>
                                </div>
                                <div class="col-lg-2">
                                    <select name="per_page" class="form-select" aria-label="Số dòng mỗi trang">
                                        @foreach ($allowedPerPage as $size)
                                            <option value="{{ $size }}" @selected($perPage === $size)>{{ $size }} dòng</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-auto">
                                    <button type="submit" class="btn btn-primary">Lọc</button>
                                    @if ($q !== '' || $status !== 'all' || $perPage !== 15)
                                        <a href="{{ route('admin.students.index') }}" class="btn btn-light">Xóa lọc</a>
                                    @endif
                                </div>
                            </form>
                        </div>
                    </div>
                </div>

                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table text-nowrap mb-0 table-centered table-hover">
                            <thead class="table-light">
                                <tr>
                                    <th>STT</th>
                                    <th>Học sinh</th>
                                    <th>Email</th>
                                    <th>Số điện thoại</th>
                                    <th>Ngày tạo</th>
                                    <th>Trạng thái</th>
                                    <th>Đăng nhập bằng</th>
                                    <th class="text-end">Thao tác</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($students as $student)
                                    <tr>
                                        <td>{{ $students->firstItem() + $loop->index }}</td>
                                        <td class="fw-semibold">{{ $student->name }}</td>
                                        <td>{{ $student->email ?: 'Chưa có' }}</td>
                                        <td>{{ $student->phone ?: 'Chưa có' }}</td>
                                        <td>{{ $student->created_at?->format('d/m/Y H:i') }}</td>
                                        <td>
                                            <span class="badge {{ $student->is_active ? 'badge-success-soft text-success' : 'badge-danger-soft text-danger' }}">
                                                {{ $student->is_active ? 'Hoạt động' : 'Đã tắt' }}
                                            </span>
                                        </td>
                                        <td>
                                            <div class="d-flex gap-2">
                                                @forelse ($student->login_methods ?? [] as $method)
                                                    <img src="{{ asset('icons/' . $method . '.svg') }}" alt="{{ $method }}"
                                                        title="{{ strtoupper($method) }}" width="20" height="20">
                                                @empty
                                                    <img src="{{ asset('icons/local.svg') }}" alt="Tài khoản nội bộ"
                                                        title="Tài khoản nội bộ" width="20" height="20">
                                                @endforelse
                                            </div>
                                        </td>
                                        <td class="text-end">
                                            <form action="{{ route('admin.students.toggleStatus', $student) }}" method="POST" class="d-inline">
                                                @csrf
                                                @method('PATCH')
                                                <button type="submit"
                                                    class="btn btn-sm {{ $student->is_active ? 'btn-outline-danger' : 'btn-outline-success' }}"
                                                    title="{{ $student->is_active ? 'Tắt hoạt động' : 'Bật hoạt động' }}">
                                                    <i data-feather="{{ $student->is_active ? 'user-x' : 'user-check' }}" class="icon-xs me-1"></i>
                                                    {{ $student->is_active ? 'Tắt' : 'Bật' }}
                                                </button>
                                            </form>
                                            <a class="btn btn-ghost btn-icon btn-sm rounded-circle" href="{{ route('admin.students.edit', $student) }}" title="Chỉnh sửa">
                                                <i data-feather="edit" class="icon-xs"></i>
                                            </a>
                                            <form action="{{ route('admin.students.destroy', $student) }}" method="POST" class="d-inline"
                                                onsubmit="return confirm('Bạn có chắc chắn muốn xóa học sinh {{ addslashes($student->name) }}?')">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-ghost btn-icon btn-sm rounded-circle text-danger" title="Xóa">
                                                    <i data-feather="trash-2" class="icon-xs"></i>
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="8" class="text-center py-5">
                                            <i data-feather="users" class="icon-lg text-muted mb-2"></i>
                                            <p class="text-muted mb-0">Không tìm thấy học sinh phù hợp.</p>
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>

                @if ($students->hasPages())
                    <div class="card-footer d-flex flex-column flex-md-row align-items-center justify-content-between gap-2">
                        <div class="text-muted small">
                            Hiển thị {{ $students->firstItem() }}–{{ $students->lastItem() }} trong {{ $students->total() }} học sinh
                        </div>
                        {{ $students->onEachSide(1)->links() }}
                    </div>
                @elseif ($students->total() > 0)
                    <div class="card-footer text-muted small">
                        Hiển thị {{ $students->total() }} học sinh
                    </div>
                @endif
            </div>
        </div>
    </div>
@endsection
