import { useEffect, useState } from 'react';
import { Alert, App as AntApp, Button, DatePicker, Form, Modal, Typography } from 'antd';
import { DeleteOutlined } from '@ant-design/icons';
import type { Dayjs } from 'dayjs';
import api from '../services/api';

const DATETIME_FORMAT = 'DD/MM/YYYY HH:mm:ss';
const API_FORMAT = 'YYYY-MM-DD HH:mm:ss';

type DeleteRangeModalProps = {
  open: boolean;
  onClose: () => void;
  /** Nama data yang dihapus, mis. "histori sensor" atau "riwayat penyiraman". */
  subject: string;
  previewUrl: string;
  deleteUrl: string;
  /** Parameter tambahan yang ikut dikirim (mis. device_id). */
  params?: Record<string, any>;
  onDeleted?: (deleted: number) => void;
};

export default function DeleteRangeModal({
  open,
  onClose,
  subject,
  previewUrl,
  deleteUrl,
  params,
  onDeleted,
}: DeleteRangeModalProps) {
  const { message, modal } = AntApp.useApp();
  const [start, setStart] = useState<Dayjs | null>(null);
  const [end, setEnd] = useState<Dayjs | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [checking, setChecking] = useState(false);

  useEffect(() => {
    if (open) {
      setStart(null);
      setEnd(null);
      setError(null);
      setChecking(false);
    }
  }, [open]);

  const validate = () => {
    if (!start || !end) {
      setError('Tanggal & waktu mulai dan selesai wajib diisi.');
      return false;
    }
    if (start.isAfter(end)) {
      setError('Waktu mulai tidak boleh lebih besar dari waktu selesai.');
      return false;
    }
    setError(null);
    return true;
  };

  const rangeParams = () =>
    start && end
      ? {
          start_datetime: start.format(API_FORMAT),
          end_datetime: end.format(API_FORMAT),
          ...(params || {}),
        }
      : {};

  const handleProceed = async () => {
    if (!validate()) return;

    setChecking(true);
    try {
      const preview = await api.get(previewUrl, { params: rangeParams() });
      const count: number = preview.data?.count ?? 0;
      const skippedActive: number = preview.data?.skipped_active ?? 0;

      if (count === 0) {
        setError(
          skippedActive > 0
            ? 'Sesi penyiraman yang masih berjalan (Running) tidak dapat dihapus. Tidak ada data lain pada rentang waktu tersebut.'
            : `Tidak ada ${subject} pada rentang waktu tersebut.`,
        );
        return;
      }

      setError(null);

      const skippedNote =
        skippedActive > 0
          ? ` ${skippedActive} sesi yang masih berjalan (Running) akan dilewati dan tidak dihapus.`
          : '';

      modal.confirm({
        title: 'Konfirmasi Hapus Data',
        content: (
          <div className="space-y-2">
            <Typography.Paragraph style={{ marginBottom: 0 }}>
              Apakah Anda yakin ingin menghapus seluruh <strong>{count}</strong> {subject} pada rentang{' '}
              <strong>{start?.format(DATETIME_FORMAT)}</strong> sampai{' '}
              <strong>{end?.format(DATETIME_FORMAT)}</strong>?
            </Typography.Paragraph>
            <Typography.Paragraph type="danger" style={{ marginBottom: 0 }}>
              Tindakan ini tidak dapat dibatalkan.{skippedNote}
            </Typography.Paragraph>
          </div>
        ),
        okText: 'Hapus Data',
        okButtonProps: { danger: true },
        cancelText: 'Batal',
        onOk: async () => {
          try {
            const res = await api.delete(deleteUrl, { params: rangeParams() });
            const deleted: number = res.data?.deleted ?? count;
            message.success(res.data?.message || `Berhasil menghapus ${deleted} ${subject}.`);
            onClose();
            onDeleted?.(deleted);
          } catch (e: any) {
            const msg =
              e?.response?.data?.message ||
              e?.response?.data?.errors?.start_datetime?.[0] ||
              `Gagal menghapus ${subject}. Silakan coba lagi.`;
            message.error(msg);
          }
        },
      });
    } catch (e: any) {
      const msg =
        e?.response?.data?.message ||
        e?.response?.data?.errors?.start_datetime?.[0] ||
        'Gagal memeriksa data pada rentang waktu tersebut.';
      setError(msg);
    } finally {
      setChecking(false);
    }
  };

  return (
    <Modal
      open={open}
      title="Hapus Data Berdasarkan Rentang Waktu"
      onCancel={onClose}
      footer={[
        <Button key="cancel" onClick={onClose} disabled={checking}>
          Batal
        </Button>,
        <Button
          key="delete"
          danger
          type="primary"
          icon={<DeleteOutlined />}
          loading={checking}
          onClick={handleProceed}
        >
          Hapus Data
        </Button>,
      ]}
    >
      <Typography.Paragraph type="secondary">
        Pilih rentang tanggal dan waktu data yang ingin dihapus. Data dalam rentang tersebut akan dihapus
        secara permanen.
      </Typography.Paragraph>

      <Form layout="vertical">
        <Form.Item label="Tanggal & Waktu Mulai" required style={{ marginBottom: 16 }}>
          <DatePicker
            value={start}
            onChange={(v) => {
              setStart(v);
              setError(null);
            }}
            showTime={{ format: 'HH:mm:ss' }}
            format={DATETIME_FORMAT}
            placeholder="Pilih tanggal & waktu mulai"
            style={{ width: '100%' }}
          />
        </Form.Item>
        <Form.Item label="Tanggal & Waktu Selesai" required style={{ marginBottom: 16 }}>
          <DatePicker
            value={end}
            onChange={(v) => {
              setEnd(v);
              setError(null);
            }}
            showTime={{ format: 'HH:mm:ss' }}
            format={DATETIME_FORMAT}
            placeholder="Pilih tanggal & waktu selesai"
            style={{ width: '100%' }}
          />
        </Form.Item>
      </Form>

      {error && <Alert type="error" showIcon message={error} />}
    </Modal>
  );
}
