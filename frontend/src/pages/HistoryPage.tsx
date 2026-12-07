import { useEffect, useState } from 'react';
import { Card, Table, Tag, Space, DatePicker, Select, Button, message } from 'antd';
import { DeleteOutlined } from '@ant-design/icons';
import dayjs from 'dayjs';
import api from '../services/api';
import { fmtDateTime } from '../utils/format';
import DeleteRangeModal from '../components/DeleteRangeModal';

export default function HistoryPage() {
  const [data, setData] = useState<any[]>([]);
  const [loading, setLoading] = useState(false);
  const [page, setPage] = useState(1);
  const [perPage, setPerPage] = useState(10);
  const [total, setTotal] = useState(0);
  const [filters, setFilters] = useState<any>({});
  const [sorter, setSorter] = useState<any>({ sort_by: 'recorded_at', sort_direction: 'desc' });
  const [deleteOpen, setDeleteOpen] = useState(false);

  const load = async (p = page, pp = perPage, f = filters, s = sorter) => {
    setLoading(true);
    try {
      const params: any = { page: p, per_page: pp, ...f, ...s };
      const r = await api.get('/sensors/history', { params });
      setData(r.data.data); setTotal(r.data.total);
      return r.data;
    } catch (e: any) { message.error(e?.response?.data?.message || 'Gagal memuat histori'); return null; }
    finally { setLoading(false); }
  };
  useEffect(() => { load(); }, []);

  // Setelah hapus: pertahankan filter, lalu koreksi halaman bila halaman aktif kosong.
  const refreshAfterDelete = async () => {
    const res = await load(page, perPage, filters, sorter);
    if (!res) return;
    const lastPage = Math.max(1, Math.ceil((res.total ?? 0) / perPage));
    if (page > lastPage || ((res.data?.length ?? 0) === 0 && page > 1)) {
      setPage(lastPage);
      await load(lastPage, perPage, filters, sorter);
    }
  };

  const exportExcel = async () => {
    try {
      const r = await api.get('/sensors/export', { params: { ...filters, ...sorter }, responseType: 'blob' });
      const url = URL.createObjectURL(r.data);
      const a = document.createElement('a'); a.href = url; a.download = `histori_sensor_${dayjs().format('YYYYMMDD_HHmmss')}.xlsx`; a.click();
      URL.revokeObjectURL(url);
    } catch { message.error('Gagal export Excel'); }
  };

  return (
    <Card
      title="Histori Sensor"
      extra={
        <Space wrap>
          <Button onClick={exportExcel}>Export Excel</Button>
          <Button danger icon={<DeleteOutlined />} onClick={() => setDeleteOpen(true)}>
            Hapus Data
          </Button>
        </Space>
      }
    >
      <Space wrap className="mb-4">
        <DatePicker.RangePicker onChange={(v) => setFilters({ ...filters, start_date: v?.[0]?.format('YYYY-MM-DD'), end_date: v?.[1]?.format('YYYY-MM-DD') })} />
        <Select allowClear placeholder="Status Pompa" style={{ width: 150 }} options={[{value:'true',label:'ON'},{value:'false',label:'OFF'}]} onChange={(v) => setFilters({ ...filters, pump_status: v })} />
        <Select allowClear placeholder="Mode" style={{ width: 140 }} options={[{value:'manual',label:'Manual'},{value:'automatic',label:'Otomatis'}]} onChange={(v) => setFilters({ ...filters, irrigation_mode: v })} />
        <Button type="primary" onClick={() => { setPage(1); load(1, perPage, filters, sorter); }}>Terapkan</Button>
        <Button onClick={() => { const f={}; setFilters(f); setPage(1); load(1, perPage, f, sorter); }}>Reset</Button>
      </Space>
      <Table rowKey="id" loading={loading} dataSource={data} scroll={{ x: 900 }}
        pagination={{ current: page, pageSize: perPage, total, showSizeChanger: true, onChange: (p, ps) => { setPage(p); setPerPage(ps); load(p, ps); } }}
        onChange={(_, __, s: any) => {
          const next = { sort_by: s.field || 'recorded_at', sort_direction: s.order === 'ascend' ? 'asc' : 'desc' };
          setSorter(next); load(page, perPage, filters, next);
        }}
        columns={[
          { title: 'No', render: (_, __, i) => (page - 1) * perPage + i + 1, width: 70 },
          { title: 'Waktu', dataIndex: 'recorded_at', render: fmtDateTime, sorter: true },
          { title: 'Suhu (°C)', dataIndex: 'temperature', sorter: true },
          { title: 'Kelembaban Udara (%)', dataIndex: 'air_humidity', sorter: true },
          { title: 'Kelembaban Tanah (%)', dataIndex: 'soil_moisture', sorter: true },
          { title: 'Status Pompa', dataIndex: 'pump_status', render: (v) => <Tag color={v ? 'green' : 'default'}>{v ? 'ON' : 'OFF'}</Tag> },
          { title: 'Mode', dataIndex: 'irrigation_mode', render: (v) => <Tag color={v === 'automatic' ? 'blue' : 'gold'}>{v === 'automatic' ? 'Otomatis' : 'Manual'}</Tag> },
        ]} />

      <DeleteRangeModal
        open={deleteOpen}
        onClose={() => setDeleteOpen(false)}
        subject="histori sensor"
        previewUrl="/sensors/history/delete-preview"
        deleteUrl="/sensors/history"
        onDeleted={() => refreshAfterDelete()}
      />
    </Card>
  );
}
