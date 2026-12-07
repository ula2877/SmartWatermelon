import { Layout, Menu, Button, Drawer, Tag, Space, Typography } from 'antd';
import { useEffect, useState } from 'react';
import { Outlet, useLocation, useNavigate } from 'react-router-dom';
import { LayoutDashboard, History, Droplets, Settings, Cpu, Menu as MenuIcon, RefreshCw, Wifi, WifiOff, User } from 'lucide-react';
import dayjs from 'dayjs';
import { useAuthStore } from '../stores/authStore';

const { Sider, Header, Content } = Layout;

export default function AppLayout({ isOnline, lastUpdate, onRefresh }: { isOnline?: boolean; lastUpdate?: string; onRefresh?: () => void }) {
  const [collapsed, setCollapsed] = useState(false);
  const [mobileOpen, setMobileOpen] = useState(false);
  const nav = useNavigate();
  const loc = useLocation();
  const { user, token, logout, fetchMe } = useAuthStore();

  useEffect(() => { if (token && !user) fetchMe(); }, [token, user, fetchMe]);

  const items = [
    { key: '/', icon: <LayoutDashboard size={18} />, label: 'Dashboard' },
    { key: '/history', icon: <History size={18} />, label: 'Histori Sensor' },
    { key: '/irrigation', icon: <Droplets size={18} />, label: 'Riwayat Penyiraman' },
    { key: '/settings', icon: <Settings size={18} />, label: 'Pengaturan' },
    { key: '/devices', icon: <Cpu size={18} />, label: 'Perangkat IoT' },
    { key: '/profile', icon: <User size={18} />, label: 'Profil' },
  ];

  const title = items.find((i) => i.key === loc.pathname)?.label ?? 'Dashboard';
  const menu = (
    <Menu
      mode="inline"
      selectedKeys={[loc.pathname]}
      items={items}
      onClick={({ key }) => { nav(key); setMobileOpen(false); }}
      style={{ border: 'none' }}
    />
  );

  return (
    <Layout style={{ minHeight: '100vh' }}>
      <Sider collapsible collapsed={collapsed} onCollapse={setCollapsed} breakpoint="lg" collapsedWidth={72} width={240}
        style={{ background: '#fff', borderRight: '1px solid #e5e7eb' }} className="!hidden lg:!block">
        <div className="px-4 py-5 text-lg font-bold text-emerald-700">{collapsed ? 'SI' : 'Smart Irrigation'}</div>
        {menu}
      </Sider>
      <Drawer open={mobileOpen} onClose={() => setMobileOpen(false)} placement="left" width={260} styles={{ body: { padding: 0 } }}>
        <div className="px-4 py-5 text-lg font-bold text-emerald-700">Smart Irrigation</div>
        {menu}
      </Drawer>
      <Layout>
        <Header style={{ background: '#fff', padding: '0 16px', borderBottom: '1px solid #e5e7eb', display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 12, position: 'sticky', top: 0, zIndex: 20 }}>
          <Space>
            <Button className="lg:!hidden" icon={<MenuIcon size={18} />} onClick={() => setMobileOpen(true)} />
            <div>
              <Typography.Title level={4} style={{ margin: 0, fontSize: 18 }}>{title}</Typography.Title>
              <div className="text-xs text-gray-500">{dayjs().format('dddd, DD MMMM YYYY HH:mm')}</div>
            </div>
          </Space>
          <Space wrap>
            <Tag color={isOnline ? 'green' : 'red'} icon={isOnline ? <Wifi size={12} /> : <WifiOff size={12} />}>
              {isOnline ? 'ESP32 Online' : 'ESP32 Offline'}
            </Tag>
            {lastUpdate && <span className="text-xs text-gray-500 hidden md:inline">Update: {lastUpdate}</span>}
            <Button icon={<RefreshCw size={16} />} onClick={onRefresh}>Refresh</Button>
            {user ? (
              <>
                <Button onClick={() => nav('/profile')}>{user.name}</Button>
                <Button onClick={() => { logout(); nav('/login'); }}>Keluar</Button>
              </>
            ) : <Button type="primary" onClick={() => nav('/login')}>Masuk</Button>}
          </Space>
        </Header>
        <Content style={{ padding: 16 }}>
          <Outlet />
        </Content>
      </Layout>
    </Layout>
  );
}
