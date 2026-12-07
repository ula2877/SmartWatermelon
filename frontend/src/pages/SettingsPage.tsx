import { useState } from 'react';
import { Card, Form, InputNumber, Select, Button, message, Row, Col, Typography, Alert } from 'antd';
import api from '../services/api';
import type { DashboardData } from '../types';

export default function SettingsPage({ dashboard, onSaved }: { dashboard: DashboardData | null; onSaved: () => void }) {
  const [form] = Form.useForm();
  const [saving, setSaving] = useState(false);
  const deviceId = dashboard?.device?.id;

  const save = async (v: any) => {
    setSaving(true);
    try {
      const { data } = await api.put('/irrigation/settings', { ...v, device_id: deviceId });
      if (data?.mqtt?.published !== true) {
        message.warning('Pengaturan tersimpan di database, tetapi konfirmasi MQTT tidak diterima.');
      } else {
        message.success(data.message || 'Pengaturan berhasil disimpan dan dikirim ke perangkat.');
      }
      onSaved();
    } catch (e: any) {
      message.error(e?.response?.data?.message || 'Gagal menyimpan pengaturan atau mengirim ke MQTT.');
    } finally {
      setSaving(false);
    }
  };

  return (
    <div className="space-y-4">
      {!localStorage.getItem('token') && <Alert type="warning" showIcon message="Masuk diperlukan untuk menyimpan pengaturan/kontrol." />}
      <Card title="Pengaturan Penyiraman & Monitoring">
        <Form
          key={dashboard?.settings ? `${deviceId}-${dashboard.settings.config_version}` : 'settings-loading'}
          form={form}
          layout="vertical"
          onFinish={save}
          initialValues={dashboard?.settings ? { ...dashboard.settings, device_id: deviceId } : undefined}
        >
          <Form.Item name="device_id" hidden><InputNumber /></Form.Item>
          <Row gutter={16}>
            <Col xs={24} md={8}><Form.Item name="mode" label="Mode Default" rules={[{ required: true }]}><Select options={[{value:'manual',label:'Manual'},{value:'automatic',label:'Otomatis'}]} /></Form.Item></Col>
            <Col xs={24} md={8}><Form.Item name="threshold_on" label="Threshold ON (%)" rules={[{ required: true }]}><InputNumber min={0} max={100} className="w-full" /></Form.Item></Col>
            <Col xs={24} md={8}><Form.Item name="threshold_off" label="Threshold OFF (%)" rules={[{ required: true }]}><InputNumber min={0} max={100} className="w-full" /></Form.Item></Col>
            <Col xs={24} md={8}><Form.Item name="max_pump_duration" label="Durasi Maks Pompa (detik)" rules={[{ required: true }]}><InputNumber min={1} className="w-full" /></Form.Item></Col>
            <Col xs={24} md={8}><Form.Item name="min_irrigation_interval" label="Jeda Minimal (detik)" rules={[{ required: true }]}><InputNumber min={0} className="w-full" /></Form.Item></Col>
            <Col xs={24} md={8}><Form.Item name="offline_timeout" label="Batas Offline (detik)" rules={[{ required: true }]}><InputNumber min={10} className="w-full" /></Form.Item></Col>
            <Col xs={24} md={8}><Form.Item name="sensor_read_interval" label="Interval Baca Sensor (detik)" rules={[{ required: true }]}><InputNumber min={1} className="w-full" /></Form.Item></Col>
            <Col xs={24} md={8}><Form.Item name="data_send_interval" label="Interval Kirim Data (detik)" rules={[{ required: true }]}><InputNumber min={1} className="w-full" /></Form.Item></Col>
          </Row>
          <Typography.Title level={5}>Kalibrasi Sensor Tanah</Typography.Title>
          <Row gutter={16}>
            <Col xs={24} md={8}><Form.Item name="dry_adc" label="ADC Kering" rules={[{ required: true }]}><InputNumber min={0} max={4095} className="w-full" /></Form.Item></Col>
            <Col xs={24} md={8}><Form.Item name="wet_adc" label="ADC Basah" rules={[{ required: true }]}><InputNumber min={0} max={4095} className="w-full" /></Form.Item></Col>
          </Row>
          <Button type="primary" htmlType="submit" loading={saving} disabled={saving}>Simpan Pengaturan</Button>
        </Form>
      </Card>
    </div>
  );
}
