import { Card, Form, Input, Button, Typography, message } from 'antd';
import { useNavigate } from 'react-router-dom';
import { useAuthStore } from '../stores/authStore';

export default function LoginPage() {
  const login = useAuthStore((s) => s.login);
  const nav = useNavigate();
  const [form] = Form.useForm();

  return (
    <div className="min-h-screen flex items-center justify-center bg-emerald-50 p-4">
      <Card className="w-full max-w-md shadow-sm">
        <Typography.Title level={3} style={{ marginBottom: 0 }}>Masuk Dashboard</Typography.Title>
        <p className="text-gray-500 mb-6">Smart Irrigation Monitoring & Control</p>
        <Form form={form} layout="vertical" onFinish={async (v) => {
          try { await login(v.email, v.password); message.success('Berhasil masuk'); nav('/'); }
          catch (e: any) { message.error(e?.response?.data?.message || 'Gagal masuk'); }
        }} initialValues={{ email: 'admin@smart-irrigation.local', password: 'password123' }}>
          <Form.Item name="email" label="Email" rules={[{ required: true, type: 'email' }]}><Input /></Form.Item>
          <Form.Item name="password" label="Kata Sandi" rules={[{ required: true }]}><Input.Password /></Form.Item>
          <Button type="primary" htmlType="submit" block>Masuk</Button>
        </Form>
      </Card>
    </div>
  );
}
