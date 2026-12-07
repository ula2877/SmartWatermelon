import { useEffect, useState } from 'react';
import { Card, Table, Tag, message } from 'antd';
import api from '../services/api';
import { fmtDateTime } from '../utils/format';

export default function DevicesPage() {
  const [data, setData] = useState<any[]>([]);
  const [loading, setLoading] = useState(true);
  const load = async () => {
    setLoading(true);
    try { const r = await api.get('/devices'); setData(r.data.data); }
    catch (e: any) { message.error(e?.response?.data?.message || 'Gagal memuat perangkat'); }
    finally { setLoading(false); }
  };
  useEffect(() => { load(); }, []);
  return (
    <Card title="Perangkat IoT">
      <Table rowKey="id" loading={loading} dataSource={data} pagination={false} scroll={{ x: 900 }} columns={[
        { title: 'Nama', dataIndex: 'name' },
        { title: 'Device ID', dataIndex: 'device_uid' },
        { title: 'Status', render: (_, r) => <Tag color={r.is_online ? 'green' : 'red'}>{r.is_online ? 'Online' : 'Offline'}</Tag> },
        { title: 'IP Terakhir', dataIndex: 'last_ip', render: (v) => v || '-' },
        { title: 'Firmware', dataIndex: 'firmware_version', render: (v) => v || '-' },
        { title: 'Last Seen', dataIndex: 'last_seen_at', render: fmtDateTime },
        { title: 'Sensor', dataIndex: 'sensor_status', render: (v) => <Tag color={v === 'ok' ? 'green' : 'orange'}>{v}</Tag> },
        { title: 'Relay', dataIndex: 'pump_actual_status', render: (v) => <Tag color={v ? 'green' : 'default'}>{v ? 'ON' : 'OFF'}</Tag> },
        { title: 'Config', render: (_, r) => <Tag color={r.config_synced ? 'green' : 'gold'}>{r.config_synced ? 'Sinkron' : 'Belum Sinkron'}</Tag> },
      ]} />
    </Card>
  );
}
