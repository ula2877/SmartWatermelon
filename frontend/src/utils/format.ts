import dayjs from 'dayjs';
import utc from 'dayjs/plugin/utc';
import timezone from 'dayjs/plugin/timezone';

dayjs.extend(utc);
dayjs.extend(timezone);

const APP_TZ = 'Asia/Jakarta';

export const fmtDateTime = (v?: string | null) => v ? dayjs(v).tz(APP_TZ).format('DD/MM/YYYY HH:mm:ss') : '-';
export const fmtTime = (v?: string | null) => v ? dayjs(v).tz(APP_TZ).format('HH:mm:ss') : '-';
export const fmtNumber = (v?: number | null, digits = 1) => v === null || v === undefined ? '-' : Number(v).toFixed(digits);
