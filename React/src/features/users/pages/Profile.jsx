import React, { useState, useEffect, useRef } from 'react';
import { Modal, Input, DatePicker } from 'antd';
import { UploadOutlined } from '@ant-design/icons';
import useAuth from '@/features/auth/store/auth.store';
import avatar_default from '@/assets/images/avatar_default.svg';
import icon_edit_avatar from '@/assets/images/icon_edit_avatar.svg';
import next_right from '@/assets/images/next-right.svg';
import moment from 'moment';
import './Profile.css';
import { updateProfile, sendContactOtp, verifyContactOtp } from '../api/users.api';
const VITE_API_LARAVEL_SERVER = import.meta.env.VITE_API_BASE_URL;
import { toast } from "react-toastify";
import dayjs from 'dayjs';

export default function Profile() {
  const { user, setUser } = useAuth();
  const [modalVisible, setModalVisible] = useState(false);
  const [loading, setLoading] = useState(false);
  const [contactModal, setContactModal] = useState({ open: false, type: 'email', value: '', otp: '', sent: false });
  const [form, setForm] = useState({
    avatar: null,
    name: '',
    birthday: null,
    email: '',
    phone: '',
  });
  const avatarInputRef = useRef(null);
  const avatarSrc = user?.avatar_url
    ? (/^https?:\/\//i.test(user.avatar_url)
      ? user.avatar_url
      : `${VITE_API_LARAVEL_SERVER}/storage/${user.avatar_url}`)
    : avatar_default;

  useEffect(() => {
    if (user) {
      setForm({
        avatar: null,
        name: user.name || '',
        birthday: user.birthday
          ? dayjs(user.birthday, 'YYYY-MM-DD')
          : null,
        email: user.email || '',
        phone: user.phone || '',
      });
    }
  }, [user]);


  const openModal = () => setModalVisible(true);
  const closeModal = () => setModalVisible(false);

  const onEdit = (field) => {
    if (field === 'avatar') {
      avatarInputRef.current?.click();
    } else if (field === 'email' || field === 'phone') {
      setContactModal({
        open: true,
        type: field,
        value: user?.[field] || '',
        otp: '',
        sent: false,
      });
    } else {
      openModal();
    }
  };

  const handleChange = (field, value) => {
    setForm(prev => ({ ...prev, [field]: value }));
  };

  const handleSubmit = async () => {
    setLoading(true);

    try {
      const fd = new FormData();
      if (form.avatar) fd.append("avatar", form.avatar);

      fd.append("name", form.name ?? "");
      fd.append("birthday", form.birthday ? form.birthday.format("YYYY-MM-DD") : "");
      const result = await updateProfile(fd);
      setUser(result.user);
      toast.success("Lưu thông tin thành công");
      closeModal();

    } catch (err) {
      toast.error(err?.response?.data?.message || "Lưu thông tin thất bại");
    } finally {
      setLoading(false);
    }
  };

  const handleContactSubmit = async () => {
    const value = contactModal.value.trim();
    if (!value) {
      toast.error(contactModal.type === 'email' ? 'Vui lòng nhập email' : 'Vui lòng nhập số điện thoại');
      return;
    }

    setLoading(true);
    try {
      if (!contactModal.sent) {
        const result = await sendContactOtp(contactModal.type, value);
        setContactModal(prev => ({ ...prev, value, sent: true }));
        toast.success(result.message);
      } else {
        const result = await verifyContactOtp(contactModal.type, value, contactModal.otp.trim());
        setUser(result.user);
        setContactModal(prev => ({ ...prev, open: false }));
        toast.success(result.message);
      }
    } catch (err) {
      const errors = err?.response?.data?.errors;
      const message = errors ? Object.values(errors).flat()[0] : err?.response?.data?.message;
      toast.error(message || 'Không thể cập nhật thông tin đăng nhập');
    } finally {
      setLoading(false);
    }
  };


  const onChangePassword = () => toast.info('Vui lòng dùng chức năng Quên mật khẩu để đặt mật khẩu mới');
  const onDeleteAccount = () => toast.info('Vui lòng liên hệ quản trị viên để yêu cầu xóa tài khoản');

  return (
    <div className="profile-page">
      <h3 className="profile-title">THÔNG TIN TÀI KHOẢN</h3>

      <div className="profile-card">
        <div className="profile-section">
          <div className="section-title">Thông tin cá nhân</div>

          {['avatar', 'name', 'birthday', 'email', 'phone'].map(field => (
            <button
              key={field}
              className="profile-row active-hover"
              onClick={() => onEdit(field)}
            >
              <div className="row-label">
                {field === 'avatar' ? 'Ảnh đại diện' :
                  field === 'name' ? 'Họ tên' :
                    field === 'birthday' ? 'Ngày sinh' :
                      field === 'email' ? 'Địa chỉ Email' :
                        'Số điện thoại'}
              </div>
              <div className="row-value">
                {field === 'avatar' ? (
                  <div className="avatar-cell">
                    <img src={avatarSrc} alt="Ảnh đại diện" />
                    <div className="avatar-overlay"></div>
                    <div className='avatar-cell-edit-icon'>
                      <img src={icon_edit_avatar} alt="" />
                    </div>
                  </div>
                ) : (
                  <>
                    {field === 'birthday'
                      ? (user?.birthday
                        ? moment(user.birthday).format('DD-MM-YYYY')
                        : '—')
                      : (user?.[field] || '—')}
                    <img src={next_right} alt="" />
                  </>
                )}
              </div>
            </button>
          ))}
        </div>

        <div className="profile-section">
          <div className="section-title">Mật khẩu</div>

          <button className="profile-row" onClick={onChangePassword}>
            <div className="row-label">Mật khẩu</div>
            <div className="row-value">********
              <img src={next_right} alt="" />
            </div>
          </button>
        </div>

        <div className="profile-section profile-section-end">
          <div className="section-title">Nâng cao</div>

          <button className="profile-row danger" onClick={onDeleteAccount}>
            <div className="row-label">Xoá tài khoản</div>
            <div className="row-value">
              <img src={next_right} alt="" />
            </div>
          </button>
        </div>
      </div>
      <Modal
        title="Chỉnh sửa thông tin cá nhân"
        open={modalVisible}
        onCancel={closeModal}
        onOk={handleSubmit}
        confirmLoading={loading}
        okText="Lưu"
        cancelText="Hủy"
        className='modal-edit-user'
      >

        <div style={{ marginBottom: 16, marginTop: 20 }}>
          <Input value={form.name} placeholder='Họ và tên' onChange={e => handleChange('name', e.target.value)} />
        </div>

        <div
          style={{ marginBottom: 16 }}
          onWheel={(e) => e.preventDefault()}
        >
          <DatePicker
            placeholder="Ngày sinh"
            value={form.birthday}
            onChange={(date) => handleChange('birthday', date)}
            style={{ width: '100%' }}
            inputReadOnly
            disabledDate={(current) => current && current > dayjs().endOf('day')}
          />
        </div>


      </Modal>

      <Modal
        title={contactModal.type === 'email' ? 'Thay đổi email' : 'Thay đổi số điện thoại Zalo'}
        open={contactModal.open}
        onCancel={() => setContactModal(prev => ({ ...prev, open: false }))}
        onOk={handleContactSubmit}
        confirmLoading={loading}
        okText={contactModal.sent ? 'Xác minh' : 'Gửi OTP'}
        cancelText="Hủy"
        className="modal-edit-user"
      >
        <div style={{ marginBottom: 16, marginTop: 20 }}>
          <Input
            type={contactModal.type === 'email' ? 'email' : 'tel'}
            value={contactModal.value}
            disabled={contactModal.sent}
            placeholder={contactModal.type === 'email' ? 'Email mới' : 'Số điện thoại mới'}
            onChange={e => setContactModal(prev => ({ ...prev, value: e.target.value }))}
          />
        </div>
        {contactModal.sent && (
          <Input
            value={contactModal.otp}
            inputMode="numeric"
            maxLength={6}
            placeholder="Nhập mã OTP gồm 6 chữ số"
            onChange={e => setContactModal(prev => ({ ...prev, otp: e.target.value.replace(/\D/g, '') }))}
          />
        )}
      </Modal>

      <input
        type="file"
        accept="image/*"
        ref={avatarInputRef}
        style={{ display: 'none' }}
        onChange={async (e) => {
          const file = e.target.files[0];
          if (!file) return;

          if (!file.type.startsWith('image/')) {
            toast.error('Vui lòng chọn file ảnh');
            return;
          }

          try {
            setLoading(true);

            const fd = new FormData();
            fd.append('avatar', file);

            const result = await updateProfile(fd);
            setUser(result.user);

            toast.success('Cập nhật ảnh đại diện thành công');
          } catch {
            toast.error('Cập nhật ảnh thất bại');
          } finally {
            setLoading(false);
            e.target.value = '';
          }
        }}
      />

    </div>
  );
}
