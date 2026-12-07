import { useEffect } from 'react';
import { Card, Form, Input, Button, message, Space, Alert } from 'antd';
import api from '../services/api';
import { useAuthStore } from '../stores/authStore';

export default function ProfilePage() {
  const { user, token, fetchMe, setUser } = useAuthStore();
  const [profileForm] = Form.useForm();
  const [passwordForm] = Form.useForm();

  useEffect(() => { if (token) fetchMe(); }, [token, fetchMe]);
  useEffect(() => { if (user) profileForm.setFieldsValue({ name: user.name, email: user.email }); }, [user, profileForm]);

  if (!token) {
    return <Alert type="warning" showIcon message="Silakan masuk untuk mengelola profil." />;
  }

  return (
    <div className="grid grid-cols-1 md:grid-cols-2 gap-6 items-start">
      <Card title="Profil Akun" styles={{ body: { padding: 24 } }}>
        <Form form={profileForm} layout="vertical" onFinish={async (v) => {
          try {
            const { data } = await api.put('/auth/profile', v);
            setUser(data.user);
            message.success(data.message || 'Profil berhasil diperbarui.');
          } catch (e: any) {
            message.error(e?.response?.data?.message || 'Gagal memperbarui profil.');
          }
        }}>
          <Form.Item name="name" label="Nama" rules={[{ required: true, message: 'Nama wajib diisi' }]}>
            <Input />
          </Form.Item>
          <Form.Item name="email" label="Email" rules={[{ required: true, type: 'email', message: 'Email tidak valid' }]}>
            <Input />
          </Form.Item>
          <Form.Item style={{ marginBottom: 0, marginTop: 8 }}>
            <Space>
              <Button type="primary" htmlType="submit">Simpan Profil</Button>
            </Space>
          </Form.Item>
        </Form>
      </Card>

      <Card title="Ubah Kata Sandi" styles={{ body: { padding: 24 } }}>
        <Form form={passwordForm} layout="vertical" onFinish={async (v) => {
          try {
            const { data } = await api.put('/auth/password', v);
            message.success(data.message || 'Kata sandi berhasil diperbarui.');
            passwordForm.resetFields();
          } catch (e: any) {
            message.error(e?.response?.data?.message || 'Gagal memperbarui kata sandi.');
          }
        }}>
          <Form.Item name="current_password" label="Kata Sandi Saat Ini" rules={[{ required: true, message: 'Kata sandi saat ini wajib diisi' }]}>
            <Input.Password />
          </Form.Item>
          <Form.Item name="password" label="Kata Sandi Baru" rules={[{ required: true, min: 8, message: 'Minimal 8 karakter' }]}>
            <Input.Password />
          </Form.Item>
          <Form.Item name="password_confirmation" label="Konfirmasi Kata Sandi Baru" dependencies={['password']} rules={[
            { required: true, message: 'Konfirmasi kata sandi wajib diisi' },
            ({ getFieldValue }) => ({ validator(_, value) { if (!value || getFieldValue('password') === value) return Promise.resolve(); return Promise.reject(new Error('Konfirmasi kata sandi tidak sama')); } }),
          ]}>
            <Input.Password />
          </Form.Item>
          <Form.Item style={{ marginBottom: 0, marginTop: 8 }}>
            <Button type="primary" htmlType="submit">Ubah Kata Sandi</Button>
          </Form.Item>
        </Form>
      </Card>
    </div>
  );
}
