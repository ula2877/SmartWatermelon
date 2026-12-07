export type IrrigationMode = 'manual' | 'automatic';

export interface SensorReading {
  id: number;
  temperature: number;
  air_humidity: number;
  soil_moisture: number;
  soil_adc_raw?: number | null;
  pump_status: boolean;
  irrigation_mode: IrrigationMode;
  pump_reason?: string | null;
  recorded_at: string;
}

export interface DashboardData {
  device: {
    id: number;
    device_uid: string;
    name: string;
    is_online: boolean;
    last_seen_at?: string | null;
    firmware_version?: string | null;
    last_ip?: string | null;
    sensor_status: string;
  } | null;
  latest: SensorReading | null;
  pump: {
    actual_status: boolean;
    mode: IrrigationMode;
    pending_command?: {
      command_uid: string;
      command: 'on' | 'off';
      status: string;
      requested_at?: string;
    } | null;
    last_started_at?: string | null;
    last_duration_seconds?: number | null;
  };
  settings: {
    mode: IrrigationMode;
    threshold_on: number;
    threshold_off: number;
    max_pump_duration: number;
    min_irrigation_interval: number;
    sensor_read_interval: number;
    data_send_interval: number;
    offline_timeout: number;
    dry_adc: number;
    wet_adc: number;
    config_version: number;
  } | null;
  meta: { server_time: string; demo_mode?: boolean };
}

export interface Paginated<T> {
  data: T[];
  current_page: number;
  last_page: number;
  per_page: number;
  total: number;
}
