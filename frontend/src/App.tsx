import { ConfigProvider, App as AntApp } from 'antd';
import { BrowserRouter, Routes, Route, Navigate } from 'react-router-dom';
import { useCallback, useEffect, useState } from 'react';
import AppLayout from './layouts/AppLayout';
import DashboardPage from './pages/DashboardPage';
import HistoryPage from './pages/HistoryPage';
import IrrigationPage from './pages/IrrigationPage';
import SettingsPage from './pages/SettingsPage';
import DevicesPage from './pages/DevicesPage';
import ProfilePage from './pages/ProfilePage';
import LoginPage from './pages/LoginPage';
import api from './services/api';
import type { DashboardData } from './types';
import { fmtDateTime } from './utils/format';

export default function App() {
  const [dashboard, setDashboard] = useState<DashboardData | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);

  const fetchDashboard = useCallback(async (silent = false) => {
    if (!silent) setLoading(true);
    try {
      const { data } = await api.get('/dashboard');
      setDashboard(data.data);
      setError(null);
    } catch (e: any) {
      setError(e?.response?.data?.message || 'Gagal memuat data dashboard.');
    } finally {
      if (!silent) setLoading(false);
    }
  }, []);

  useEffect(() => { fetchDashboard(); }, [fetchDashboard]);
  useEffect(() => {
    const ms = Number(import.meta.env.VITE_POLL_DASHBOARD_MS || 5000);
    const id = setInterval(() => fetchDashboard(true), ms);
    return () => clearInterval(id);
  }, [fetchDashboard]);

  return (
    <ConfigProvider theme={{ token: { colorPrimary: '#059669', borderRadius: 10, fontFamily: 'Inter, system-ui, sans-serif' } }}>
      <AntApp>
        <BrowserRouter>
          <Routes>
            <Route path="/login" element={<LoginPage />} />
            <Route element={<AppLayout isOnline={dashboard?.device?.is_online} lastUpdate={dashboard?.latest?.recorded_at ? fmtDateTime(dashboard.latest.recorded_at) : undefined} onRefresh={() => fetchDashboard()} />}>
              <Route path="/" element={<DashboardPage dashboard={dashboard} loading={loading} error={error} onRefresh={() => fetchDashboard()} />} />
              <Route path="/history" element={<HistoryPage />} />
              <Route path="/irrigation" element={<IrrigationPage />} />
              <Route path="/settings" element={<SettingsPage dashboard={dashboard} onSaved={() => fetchDashboard(true)} />} />
              <Route path="/devices" element={<DevicesPage />} />
              <Route path="/profile" element={<ProfilePage />} />
            </Route>
            <Route path="*" element={<Navigate to="/" replace />} />
          </Routes>
        </BrowserRouter>
      </AntApp>
    </ConfigProvider>
  );
}
