import { useEffect, useMemo, useRef, useState } from 'react';
import { Card, Col, Row, Statistic, Tag, Progress, Segmented, Button, Space, Alert, message, Skeleton, Select } from 'antd';
import { Thermometer, Droplets, Sprout, Power } from 'lucide-react';
import { LineChart, Line, XAxis, YAxis, Tooltip, ResponsiveContainer, CartesianGrid, Legend } from 'recharts';
import dayjs from 'dayjs';
import api from '../services/api';
import type { DashboardData } from '../types';
import { fmtDateTime } from '../utils/format';

function statusTemp(v?: number) {
  if (v == null) return { text: 'Tidak ada data', color: 'default' as const };
  if (v < 20) return { text: 'Dingin', color: 'blue' as const };
  if (v <= 32) return { text: 'Normal', color: 'green' as const };
  if (v <= 36) return { text: 'Hangat', color: 'orange' as const };
  return { text: 'Panas', color: 'red' as const };
}
function statusHum(v?: number) {
  if (v == null) return { text: 'Tidak ada data', color: 'default' as const };
  if (v < 40) return { text: 'Kering', color: 'orange' as const };
  if (v <= 80) return { text: 'Normal', color: 'green' as const };
  return { text: 'Lembap', color: 'blue' as const };
}
function statusSoil(v?: number) {
  if (v == null) return { text: 'Tidak ada data', color: 'default' as const };
  if (v < 30) return { text: 'Kering', color: 'red' as const };
  if (v < 60) return { text: 'Normal', color: 'green' as const };
  return { text: 'Basah', color: 'blue' as const };
}

export default function DashboardPage({ dashboard, loading, error, onRefresh }: { dashboard: DashboardData | null; loading: boolean; error: string | null; onRefresh: () => void }) {
  const [range, setRange] = useState('24h');
  const [chart, setChart] = useState<any[]>([]);
  const [chartLoading, setChartLoading] = useState(false);
  const [cmdLoading, setCmdLoading] = useState(false);
  const [estopLoading, setEstopLoading] = useState(false);
  const [modeLoading, setModeLoading] = useState(false);
  const hasChartDataRef = useRef(false);

  const loadChart = async (r = range, silent = false) => {
    if (!silent && !hasChartDataRef.current) setChartLoading(true);
    try {
      const res = await api.get('/sensors/chart', { params: { range: r } });
      setChart(res.data.data || []);
      hasChartDataRef.current = true;
    } catch { /* ignore */ }
    finally { setChartLoading(false); }
  };

  useEffect(() => { loadChart(range, hasChartDataRef.current); }, [range, dashboard?.latest?.recorded_at]);

  const s = dashboard?.latest;
  const st = dashboard?.settings;
  const tempS = statusTemp(s?.temperature);
  const humS = statusHum(s?.air_humidity);
  const soilS = statusSoil(s?.soil_moisture);

  const chartData = useMemo(() => chart.map((d) => ({ ...d, time: dayjs(d.recorded_at).format(range === '1h' || range === '6h' || range === '24h' ? 'HH:mm' : 'DD/MM HH:mm') })), [chart, range]);

  const sendControl = async (command: 'on' | 'off') => {
    if (!dashboard) return;
    if (!localStorage.getItem('token')) { message.warning('Silakan masuk untuk mengontrol pompa.'); return; }
    setCmdLoading(true);
    try {
      const { data } = await api.post('/pump/control', { device_id: dashboard!.device!.id, command });
      if (data?.mqtt?.published !== true) {
        message.warning(`Perintah ${command.toUpperCase()} tersimpan, tetapi konfirmasi MQTT tidak diterima.`);
      } else {
        message.success(data.message || `Perintah ${command.toUpperCase()} berhasil dikirim ke perangkat.`);
      }
      onRefresh();
    } catch (e: any) { message.error(e?.response?.data?.message || 'Gagal mengirim perintah'); }
    finally { setCmdLoading(false); }
  };

  const changeMode = async (mode: 'manual' | 'automatic') => {
    if (!dashboard) return;
    if (!localStorage.getItem('token')) { message.warning('Silakan masuk untuk mengubah mode.'); return; }
    if (!dashboard.settings) { message.error('Pengaturan perangkat belum tersedia.'); return; }
    if (mode === dashboard.pump.mode) return;

    setModeLoading(true);
    try {
      // Selalu kirim seluruh konfigurasi terbaru, bukan hanya { mode }.
      const payload = { ...dashboard.settings, device_id: dashboard.device!.id, mode };
      const { data } = await api.put('/irrigation/settings', payload);
      if (data?.mqtt?.published !== true) {
        message.warning('Mode tersimpan di database, tetapi konfirmasi MQTT tidak diterima.');
      } else {
        message.success(`Mode ${mode === 'automatic' ? 'Otomatis' : 'Manual'} berhasil dikirim ke perangkat.`);
      }
      onRefresh();
    } catch (e: any) { message.error(e?.response?.data?.message || 'Gagal mengubah mode'); }
    finally { setModeLoading(false); }
  };

  const emergencyStop = async () => {
    if (!dashboard) return;
    if (!localStorage.getItem('token')) { message.warning('Silakan masuk untuk emergency stop.'); return; }
    setEstopLoading(true);
    try {
      const { data } = await api.post('/pump/emergency-stop', { device_id: dashboard!.device!.id });
      if (data?.mqtt?.published !== true) {
        message.warning('Emergency stop tersimpan, tetapi konfirmasi MQTT tidak diterima.');
      } else {
        message.success(data.message || 'Emergency stop berhasil dikirim ke perangkat.');
      }
      onRefresh();
    }
    catch (e: any) { message.error(e?.response?.data?.message || 'Gagal emergency stop'); }
    finally { setEstopLoading(false); }
  };

  if (loading && !dashboard) return <Skeleton active paragraph={{ rows: 10 }} />;
  if (error && !dashboard) return <Alert type="error" showIcon message={error} />;
  if (dashboard && !dashboard.device) return <Alert type="info" showIcon message="Belum ada perangkat terdaftar. Silakan daftarkan ESP32 dan kirim data pertama." />;

  return (
    <div className="space-y-4">
      {error && <Alert type="warning" showIcon message={error} />}
      {!s && <Alert type="info" showIcon message="Perangkat belum mengirim data sensor. Menampilkan nilai -- sampai data pertama diterima." />}
      <Row gutter={[16, 16]}>
        <Col xs={24} md={8}>
          <Card className="shadow-sm">
            <Space align="start" className="w-full justify-between">
              <div>
                <div className="text-gray-500 mb-1">Suhu Udara</div>
                <Statistic value={s?.temperature ?? '-'} suffix="°C" valueStyle={{ color: '#059669' }} />
                <Tag color={tempS.color} className="mt-2">{tempS.text}</Tag>
                <div className="text-xs text-gray-400 mt-2">Update: {fmtDateTime(s?.recorded_at)}</div>
              </div>
              <div className="p-3 rounded-xl bg-emerald-50 text-emerald-600"><Thermometer /></div>
            </Space>
          </Card>
        </Col>
        <Col xs={24} md={8}>
          <Card className="shadow-sm">
            <Space align="start" className="w-full justify-between">
              <div>
                <div className="text-gray-500 mb-1">Kelembaban Udara</div>
                <Statistic value={s?.air_humidity ?? '-'} suffix="%" valueStyle={{ color: '#0ea5e9' }} />
                <Tag color={humS.color} className="mt-2">{humS.text}</Tag>
                <div className="text-xs text-gray-400 mt-2">Update: {fmtDateTime(s?.recorded_at)}</div>
              </div>
              <div className="p-3 rounded-xl bg-sky-50 text-sky-600"><Droplets /></div>
            </Space>
          </Card>
        </Col>
        <Col xs={24} md={8}>
          <Card className="shadow-sm">
            <Space align="start" className="w-full justify-between">
              <div className="flex-1">
                <div className="text-gray-500 mb-1">Kelembaban Tanah</div>
                <Statistic value={s?.soil_moisture ?? '-'} suffix="%" valueStyle={{ color: '#16a34a' }} />
                <Progress percent={Math.max(0, Math.min(100, Number(s?.soil_moisture || 0)))} showInfo={false} strokeColor="#16a34a" />
                <Tag color={soilS.color} className="mt-2">{soilS.text}</Tag>
                <div className="text-xs text-gray-400 mt-2">Update: {fmtDateTime(s?.recorded_at)}</div>
              </div>
              <div className="p-3 rounded-xl bg-green-50 text-green-600"><Sprout /></div>
            </Space>
          </Card>
        </Col>
      </Row>

      <Row gutter={[16, 16]}>
        <Col xs={24} lg={16}>
          <Card title="Status Perangkat & Kontrol Pompa" className="shadow-sm">
            <Row gutter={[16, 16]}>
              <Col xs={24} md={12}>
                <div className="space-y-2 text-sm">
                  <div className="flex justify-between"><span className="text-gray-500">Perangkat</span><span className="font-medium">{dashboard!.device!.name}</span></div>
                  <div className="flex justify-between"><span className="text-gray-500">Device ID</span><span>{dashboard!.device!.device_uid}</span></div>
                  <div className="flex justify-between"><span className="text-gray-500">Koneksi</span><Tag color={dashboard!.device!.is_online ? 'green' : 'red'}>{dashboard!.device!.is_online ? 'Online' : 'Offline'}</Tag></div>
                  <div className="flex justify-between"><span className="text-gray-500">Last Seen</span><span>{fmtDateTime(dashboard!.device!.last_seen_at)}</span></div>
                  <div className="flex justify-between"><span className="text-gray-500">Sensor</span><Tag color={dashboard!.device!.sensor_status === 'ok' ? 'green' : 'orange'}>{dashboard!.device!.sensor_status}</Tag></div>
                </div>
              </Col>
              <Col xs={24} md={12}>
                <div className="space-y-3">
                  <div className="flex justify-between items-center"><span className="text-gray-500">Status Pompa</span><Tag color={dashboard?.pump.actual_status ? 'green' : 'default'}>{dashboard?.pump.actual_status ? 'ON' : 'OFF'}</Tag></div>
                  <div className="flex justify-between items-center"><span className="text-gray-500">Mode</span><Segmented value={dashboard?.pump.mode} options={[{label:'Manual',value:'manual'},{label:'Otomatis',value:'automatic'}]} disabled={modeLoading || !dashboard?.settings} onChange={(v) => changeMode(v as any)} /></div>
                  <div className="text-sm text-gray-500">Threshold ON: <b>{st?.threshold_on}%</b> | OFF: <b>{st?.threshold_off}%</b></div>
                  <div className="text-sm text-gray-500">Terakhir menyala: {fmtDateTime(dashboard?.pump.last_started_at)} | Durasi: {dashboard?.pump.last_duration_seconds ?? '-'}s</div>
                  {dashboard?.pump.pending_command && <Alert type="info" showIcon message={`Perintah ${dashboard.pump.pending_command.command.toUpperCase()}: ${dashboard.pump.pending_command.status}`} />}
                  <Space wrap>
                    <Button type="primary" icon={<Power size={16} />} disabled={dashboard?.pump.mode !== 'manual' || cmdLoading} loading={cmdLoading} onClick={() => sendControl('on')}>Nyalakan Pompa</Button>
                    <Button danger icon={<Power size={16} />} disabled={dashboard?.pump.mode !== 'manual' || cmdLoading} loading={cmdLoading} onClick={() => sendControl('off')}>Matikan Pompa</Button>
                    <Button danger onClick={emergencyStop} loading={estopLoading} disabled={estopLoading}>Emergency Stop</Button>
                  </Space>
                </div>
              </Col>
            </Row>
          </Card>
        </Col>
        <Col xs={24} lg={8}>
          <Card title="Ringkasan Sistem" className="shadow-sm">
            <div className="space-y-3 text-sm">
              <div className="flex justify-between"><span className="text-gray-500">Mode aktif</span><Tag color={dashboard?.pump.mode === 'automatic' ? 'blue' : 'gold'}>{dashboard?.pump.mode === 'automatic' ? 'Otomatis' : 'Manual'}</Tag></div>
              <div className="flex justify-between"><span className="text-gray-500">Config version</span><span>{st?.config_version}</span></div>
              <div className="flex justify-between"><span className="text-gray-500">Interval baca</span><span>{st?.sensor_read_interval}s</span></div>
              <div className="flex justify-between"><span className="text-gray-500">Interval kirim</span><span>{st?.data_send_interval}s</span></div>
              <div className="flex justify-between"><span className="text-gray-500">Offline timeout</span><span>{st?.offline_timeout}s</span></div>
              <div className="flex justify-between"><span className="text-gray-500">Waktu server</span><span>{fmtDateTime(dashboard?.meta.server_time)}</span></div>
            </div>
          </Card>
        </Col>
      </Row>

      <Card title="Grafik Monitoring" className="shadow-sm" extra={<Select value={range} onChange={setRange} style={{ width: 140 }} options={[{value:'1h',label:'1 Jam'},{value:'6h',label:'6 Jam'},{value:'24h',label:'24 Jam'},{value:'7d',label:'7 Hari'},{value:'30d',label:'30 Hari'}]} />}>
        {chartLoading ? <Skeleton active /> : chartData.length === 0 ? <Alert type="info" message="Belum ada data grafik." /> : (
          <div className="space-y-6">
            <div style={{ width: '100%', height: 260 }}>
              <div className="text-sm font-medium mb-2">Suhu Udara (°C)</div>
              <ResponsiveContainer><LineChart data={chartData}><CartesianGrid strokeDasharray="3 3" /><XAxis dataKey="time" minTickGap={30} /><YAxis /><Tooltip /><Legend /><Line type="monotone" dataKey="temperature" name="Suhu" stroke="#059669" dot={false} isAnimationActive={false} /></LineChart></ResponsiveContainer>
            </div>
            <div style={{ width: '100%', height: 260 }}>
              <div className="text-sm font-medium mb-2">Kelembaban Udara (%)</div>
              <ResponsiveContainer><LineChart data={chartData}><CartesianGrid strokeDasharray="3 3" /><XAxis dataKey="time" minTickGap={30} /><YAxis /><Tooltip /><Legend /><Line type="monotone" dataKey="air_humidity" name="Kelembaban Udara" stroke="#0ea5e9" dot={false} isAnimationActive={false} /></LineChart></ResponsiveContainer>
            </div>
            <div style={{ width: '100%', height: 260 }}>
              <div className="text-sm font-medium mb-2">Kelembaban Tanah (%)</div>
              <ResponsiveContainer><LineChart data={chartData}><CartesianGrid strokeDasharray="3 3" /><XAxis dataKey="time" minTickGap={30} /><YAxis domain={[0, 100]} /><Tooltip /><Legend /><Line type="monotone" dataKey="soil_moisture" name="Kelembaban Tanah" stroke="#16a34a" dot={false} isAnimationActive={false} /></LineChart></ResponsiveContainer>
            </div>
          </div>
        )}
      </Card>
    </div>
  );
}
