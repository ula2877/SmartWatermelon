import { create } from 'zustand';
import api from '../services/api';

interface User { id: number; name: string; email: string; }

interface AuthState {
  user: User | null;
  token: string | null;
  login: (email: string, password: string) => Promise<void>;
  logout: () => Promise<void>;
  fetchMe: () => Promise<void>;
  setUser: (u: User | null) => void;
}

export const useAuthStore = create<AuthState>((set) => ({
  user: null,
  token: localStorage.getItem('token'),
  async login(email, password) {
    const { data } = await api.post('/auth/login', { email, password });
    localStorage.setItem('token', data.token);
    set({ user: data.user, token: data.token });
  },
  async logout() {
    try { await api.post('/auth/logout'); } catch {}
    localStorage.removeItem('token');
    set({ user: null, token: null });
  },
  async fetchMe() {
    const token = localStorage.getItem('token');
    if (!token) { set({ user: null, token: null }); return; }
    try {
      const { data } = await api.get('/auth/me');
      set({ user: data.user, token });
    } catch {
      localStorage.removeItem('token');
      set({ user: null, token: null });
    }
  },
  setUser: (user) => set({ user }),
}));
