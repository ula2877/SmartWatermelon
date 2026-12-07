import { useEffect, useState } from 'react';
import { Card, Table, Tag, Space, DatePicker, Select, Button, message } from 'antd';
import { DeleteOutlined } from '@ant-design/icons';
import dayjs from 'dayjs';
import api from '../services/api';
import { fmtDateTime } from '../utils/format';
import DeleteRangeModal from '../components/DeleteRangeModal';

const REASON_LABELS: Record<string, string> = {
  manual_on: 'Manual ON',
  threshold_on: 'Threshold ON',
  manual_off: 'Manual OFF',
  threshold_off: 'Threshold OFF',
  max_duration: 'Durasi Maksimal',
  emergency_stop: 'Emergency Stop',
  recovered: 'Pemulihan Sesi',
  unknown: 'Tidak Diketahui',
};

const STATUS_LABELS: Record<string, { label: string; color: string }> = {
  active: { label: 'Running', color: 'processing' },
  completed: { label: 'Completed', color: 'green' },
  emergency_stopped: { label: 'Emergency Stopped', color: 'red' },
};

const reasonLabel = (v?: string | null) => (v ? REASON_LABELS[v] || v : '-');
const statusMeta = (v?: string) => STATUS_LABELS[v || ''] || { label: v || '-', color: 'default' };

export default function IrrigationPage() {
  const [data, setData] = useState<any[]>([]);
  const [loading, setLoading] = useState(false);
  const [page, setPage] = useState(1);
  const [perPage, setPerPage] = useState(10);
  const [total, setTotal] = useState(0);
  const [filters, setFilters] = useState<any>({});
  const [now, setNow] = useState(Date.now());
  const [deleteOpen, setDeleteOpen] = useState(false);

  const load = async (p = page, pp = perPage, f = filters) => {
    setLoading(true);
    try {
      const params: any = { page: p, per_page: pp, ...f };
      const r = await api.get('/irrigation/logs', { params });
      setData(r.data.data); setTotal(r.data.total);
      return r.data;
    } catch (e: any) { message.error(e?.response?.data?.message || 'Gagal memuat riwayat'); return null; }
    finally { setLoading(false); }
  };
  useEffect(() => { load(); }, []);

  // Setelah hapus: pertahankan filter, lalu koreksi halaman bila halaman aktif kosong.
  const refreshAfterDelete = async () => {
    const res = await load(page, perPage, filters);
    if (!res) return;
    const lastPage = Math.max(1, Math.ceil((res.total ?? 0) / perPage));
    if (page > lastPage || ((res.data?.length ?? 0) === 0 && page > 1)) {
      setPage(lastPage);
      await load(lastPage, perPage, filters);
    }
  };

  // Durasi sesi yang masih berjalan dihitung dinamis dari started_at.
  useEffect(() => {
    const id = window.setInterval(() => setNow(Date.now()), 1000);
    return () => window.clearInterval(id);
  }, []);

  const duration = (row: any) => {
    if (row.duration_seconds !== null && row.duration_seconds !== undefined) return row.duration_seconds;
    if (row.status === 'active' && row.started_at) {
      return Math.max(0, Math.floor((now - dayjs(row.started_at).valueOf()) / 1000));
    }
    return '-';
  };

  const exportExcel = async () => {
    try {
      const r = await api.get('/irrigation/export', { params: filters, responseType: 'blob' });
      const url = URL.createObjectURL(r.data);
      const a = document.createElement('a'); a.href = url; a.download = `riwayat_penyiraman_${dayjs().format('YYYYMMDD_HHmmss')}.xlsx`; a.click();
      URL.revokeObjectURL(url);
    } catch { message.error('Gagal export Excel'); }
  };

  return (
    <Card
      title="Riwayat Penyiraman"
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
        <Select allowClear placeholder="Mode" style={{ width: 140 }} options={[{value:'manual',label:'Manual'},{value:'automatic',label:'Otomatis'}]} onChange={(v) => setFilters({ ...filters, mode: v })} />
        <Select allowClear placeholder="Status" style={{ width: 190 }} options={[{value:'active',label:'Running'},{value:'completed',label:'Completed'},{value:'emergency_stopped',label:'Emergency Stopped'}]} onChange={(v) => setFilters({ ...filters, status: v })} />
        <Button type="primary" onClick={() => { setPage(1); load(1, perPage, filters); }}>Terapkan</Button>
        <Button onClick={() => { const f={}; setFilters(f); setPage(1); load(1, perPage, f); }}>Reset</Button>
      </Space>
      <Table rowKey="id" loading={loading} dataSource={data} scroll={{ x: 1100 }}
        pagination={{ current: page, pageSize: perPage, total, showSizeChanger: true, onChange: (p, ps) => { setPage(p); setPerPage(ps); load(p, ps); } }}
        columns={[
          { title: 'No', render: (_, __, i) => (page - 1) * perPage + i + 1, width: 70 },
          { title: 'Waktu Mulai', dataIndex: 'started_at', render: fmtDateTime },
          { title: 'Waktu Selesai', dataIndex: 'stopped_at', render: fmtDateTime },
          { title: 'Durasi (s)', render: (_, row) => duration(row) },
          { title: 'Mode', dataIndex: 'mode', render: (v) => <Tag color={v === 'automatic' ? 'blue' : 'gold'}>{v === 'automatic' ? 'Otomatis' : 'Manual'}</Tag> },
          { title: 'Tanah Awal (%)', dataIndex: 'start_soil_moisture', render: (v) => v ?? '-' },
          { title: 'Tanah Akhir (%)', dataIndex: 'end_soil_moisture', render: (v) => v ?? '-' },
          { title: 'Penyebab Mulai', dataIndex: 'start_reason', render: reasonLabel },
          { title: 'Penyebab Selesai', dataIndex: 'stop_reason', render: reasonLabel },
          { title: 'Status', dataIndex: 'status', render: (v) => { const m = statusMeta(v); return <Tag color={m.color}>{m.label}</Tag>; } },
        ]} />

      <DeleteRangeModal
        open={deleteOpen}
        onClose={() => setDeleteOpen(false)}
        subject="riwayat penyiraman"
        previewUrl="/irrigation/logs/delete-preview"
        deleteUrl="/irrigation/logs"
        onDeleted={() => refreshAfterDelete()}
      />
    </Card>
  );
}
