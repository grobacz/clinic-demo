import { useEffect, useRef, useCallback } from 'react';
import EventSource from 'react-native-sse';
import { Platform } from 'react-native';
import client from '../apollo-client';

type SseEvent = {
  type: string;
  payload: Record<string, unknown>;
};

type UseRealtimeUpdatesOptions = {
  physicianId: string;
  onEvent?: (event: SseEvent) => void;
  enabled?: boolean;
};

export function useRealtimeUpdates({
  physicianId,
  onEvent,
  enabled = true,
}: UseRealtimeUpdatesOptions) {
  const sseRef = useRef<EventSource<never> | null>(null);
  const reconnectTimeoutRef = useRef<ReturnType<typeof setTimeout> | null>(null);
  const reconnectAttemptsRef = useRef(0);
  const maxReconnectAttempts = 5;

  const connect = useCallback(() => {
    if (!enabled || !physicianId) return;

    const host = Platform.OS === 'android' ? '10.0.2.2' : 'localhost';
    const sse = new EventSource<never>(`http://${host}:8082/events/${physicianId}`);
    sseRef.current = sse;

    sse.addEventListener('SLOT_BOOKED' as never, (e: unknown) => {
      const event = JSON.parse(((e as Record<string, unknown>).message as string) ?? '{}') as Record<string, unknown>;
      onEvent?.({ type: 'SLOT_BOOKED', payload: event });
      client.refetchQueries({ include: 'active' });
    });

    sse.addEventListener('SLOT_CANCELLED' as never, (e: unknown) => {
      const event = JSON.parse(((e as Record<string, unknown>).message as string) ?? '{}') as Record<string, unknown>;
      onEvent?.({ type: 'SLOT_CANCELLED', payload: event });
      client.refetchQueries({ include: 'active' });
    });

    sse.addEventListener('CONFLICT_DETECTED' as never, (e: unknown) => {
      const event = JSON.parse(((e as Record<string, unknown>).message as string) ?? '{}') as Record<string, unknown>;
      onEvent?.({ type: 'CONFLICT_DETECTED', payload: event });
      client.refetchQueries({ include: 'active' });
    });

    (sse as unknown as Record<string, unknown>).onerror = () => {
      sse.close();
      sseRef.current = null;

      if (reconnectAttemptsRef.current < maxReconnectAttempts) {
        const delay = Math.min(1000 * 2 ** reconnectAttemptsRef.current, 10000);
        reconnectTimeoutRef.current = setTimeout(() => {
          reconnectAttemptsRef.current += 1;
          connect();
        }, delay);
      }
    };

    reconnectAttemptsRef.current = 0;
  }, [physicianId, enabled, onEvent]);

  const disconnect = useCallback(() => {
    if (reconnectTimeoutRef.current) {
      clearTimeout(reconnectTimeoutRef.current);
      reconnectTimeoutRef.current = null;
    }
    if (sseRef.current) {
      sseRef.current.close();
      sseRef.current = null;
    }
    reconnectAttemptsRef.current = 0;
  }, []);

  useEffect(() => {
    if (enabled) {
      connect();
    } else {
      disconnect();
    }

    return () => {
      disconnect();
    };
  }, [enabled, connect, disconnect]);

  return { connect, disconnect };
}
