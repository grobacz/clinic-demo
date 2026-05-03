import React, { useState } from 'react';
import {
  View,
  Text,
  TouchableOpacity,
  StyleSheet,
  ScrollView,
  ActivityIndicator,
  Modal,
  Platform,
} from 'react-native';
import { FlaskConical, ChevronDown, AlertCircle, CheckCircle2, XCircle } from 'lucide-react-native';

const getApiBase = () => {
  if (Platform.OS === 'android') {
    return 'http://10.0.2.2:8082';
  }
  return 'http://localhost:8082';
};

type Scenario = {
  id: string;
  name: string;
  description: string;
  requiresPhysician: boolean;
  requiresSlot: boolean;
  method: 'GET' | 'POST';
  endpoint: string;
  buildPayload: (physicianId: string, slotId: string) => Record<string, string> | null;
};

const SCENARIOS: Scenario[] = [
  {
    id: 'double-booking',
    name: 'Double Booking',
    description: 'Two sequential booking attempts for the same slot.',
    requiresPhysician: true,
    requiresSlot: true,
    method: 'POST',
    endpoint: '/api/simulation/double-booking',
    buildPayload: (physicianId, slotId) => ({ physicianId, slotId }),
  },
  {
    id: 'conflict-injection',
    name: 'Conflict Injection',
    description: 'Creates overlapping slots and books both.',
    requiresPhysician: true,
    requiresSlot: false,
    method: 'POST',
    endpoint: '/api/simulation/conflict-injection',
    buildPayload: (physicianId) => ({ physicianId }),
  },
  {
    id: 'dst-transition',
    name: 'DST Transition',
    description: 'Shows DST spring-forward gap handling.',
    requiresPhysician: false,
    requiresSlot: false,
    method: 'GET',
    endpoint: '/api/simulation/dst-transition',
    buildPayload: () => null,
  },
  {
    id: 'idempotency-replay',
    name: 'Idempotency Replay',
    description: 'Same booking request sent 3 times.',
    requiresPhysician: true,
    requiresSlot: true,
    method: 'POST',
    endpoint: '/api/simulation/idempotency-replay',
    buildPayload: (physicianId, slotId) => ({ physicianId, slotId }),
  },
  {
    id: 'cross-client-race',
    name: 'Cross-Client Race',
    description: 'Simulates web and mobile booking simultaneously.',
    requiresPhysician: true,
    requiresSlot: true,
    method: 'POST',
    endpoint: '/api/simulation/cross-client-race',
    buildPayload: (physicianId, slotId) => ({ physicianId, slotId }),
  },
];

type SimulationPanelProps = {
  physicianId?: string;
  slotId?: string;
};

export default function SimulationPanel({ physicianId, slotId }: SimulationPanelProps) {
  const [isOpen, setIsOpen] = useState(false);
  const [loading, setLoading] = useState<string | null>(null);
  const [results, setResults] = useState<Record<string, any>>({});
  const [error, setError] = useState<string | null>(null);

  const runSimulation = async (scenario: Scenario) => {
    setLoading(scenario.id);
    setError(null);

    try {
      if (scenario.requiresPhysician && !physicianId) {
        setError('Physician ID required. Select a physician first.');
        return;
      }
      if (scenario.requiresSlot && !slotId) {
        setError('Slot ID required. Select a slot first.');
        return;
      }

      const apiBase = getApiBase();
      const url = `${apiBase}${scenario.endpoint}`;

      let response: Response;
      if (scenario.method === 'POST') {
        const payload = scenario.buildPayload(physicianId ?? '', slotId ?? '');
        response = await fetch(url, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify(payload),
        });
      } else {
        response = await fetch(url);
      }

      if (!response.ok) {
        throw new Error(`HTTP ${response.status}: ${response.statusText}`);
      }

      const data = await response.json();
      setResults((prev) => ({ ...prev, [scenario.id]: data }));
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Simulation failed');
    } finally {
      setLoading(null);
    }
  };

  const renderStatusIcon = (status: string) => {
    if (status === 'success') {
      return <CheckCircle2 size={16} color="#16a34a" />;
    }
    if (status === 'failed' || status === 'optimistic_lock_failure') {
      return <XCircle size={16} color="#dc2626" />;
    }
    return <AlertCircle size={16} color="#ca8a04" />;
  };

  const renderResult = (data: any) => {
    if (!data) return null;

    return (
      <View style={styles.resultBox}>
        {data.description && (
          <Text style={styles.resultDescription}>{String(data.description)}</Text>
        )}

        {data.results && Array.isArray(data.results) && (
          <View style={styles.resultsList}>
            {data.results.map((r: any, i: number) => (
              <View key={i} style={styles.resultItem}>
                <View style={styles.resultItemHeader}>
                  {renderStatusIcon(String(r.status))}
                  <Text style={styles.resultStatus}>{String(r.status)}</Text>
                  {r.appointmentId && (
                    <Text style={styles.resultId}>
                      ID: {String(r.appointmentId).slice(0, 8)}...
                    </Text>
                  )}
                </View>
                {r.error && (
                  <Text style={styles.resultError}>{String(r.error)}</Text>
                )}
              </View>
            ))}
          </View>
        )}

        {data.webClient && (
          <View style={styles.raceResults}>
            <View style={styles.raceClient}>
              <Text style={styles.raceClientTitle}>Web Client</Text>
              <Text style={styles.raceClientStatus}>
                Status: {String(data.webClient.status)}
              </Text>
            </View>
            <View style={styles.raceClient}>
              <Text style={styles.raceClientTitle}>Mobile Client</Text>
              <Text style={styles.raceClientStatus}>
                Status: {String(data.mobileClient.status)}
              </Text>
            </View>
          </View>
        )}
      </View>
    );
  };

  if (!isOpen) {
    return (
      <TouchableOpacity
        style={styles.fab}
        onPress={() => setIsOpen(true)}
      >
        <FlaskConical size={24} color="#fff" />
        <Text style={styles.fabText}>Sim</Text>
      </TouchableOpacity>
    );
  }

  return (
    <Modal
      visible={isOpen}
      animationType="slide"
      transparent={true}
      onRequestClose={() => setIsOpen(false)}
    >
      <View style={styles.modalOverlay}>
        <View style={styles.modalContent}>
          <TouchableOpacity
            style={styles.header}
            onPress={() => setIsOpen(false)}
          >
            <View style={styles.headerLeft}>
              <FlaskConical size={20} color="#7c3aed" />
              <Text style={styles.headerTitle}>Simulation Panel</Text>
            </View>
            <ChevronDown size={20} color="#6b7280" />
          </TouchableOpacity>

          <ScrollView style={styles.scrollView}>
            {error && (
              <View style={styles.errorBox}>
                <AlertCircle size={16} color="#dc2626" />
                <Text style={styles.errorText}>{error}</Text>
              </View>
            )}

            {SCENARIOS.map((scenario) => (
              <View key={scenario.id} style={styles.scenarioCard}>
                <TouchableOpacity
                  style={styles.scenarioButton}
                  onPress={() => runSimulation(scenario)}
                  disabled={loading !== null}
                >
                  <View style={styles.scenarioHeader}>
                    <Text style={styles.scenarioName}>{scenario.name}</Text>
                    {loading === scenario.id && (
                      <ActivityIndicator size="small" color="#7c3aed" />
                    )}
                  </View>
                  <Text style={styles.scenarioDescription}>{scenario.description}</Text>
                </TouchableOpacity>

                {results[scenario.id] && renderResult(results[scenario.id])}
              </View>
            ))}

            <View style={styles.footer}>
              <Text style={styles.footerText}>
                {physicianId
                  ? `Using physician: ${physicianId.slice(0, 8)}...`
                  : 'Select a physician to enable simulations.'}
              </Text>
              {slotId && (
                <Text style={styles.footerText}>
                  Selected slot: {slotId.slice(0, 8)}...
                </Text>
              )}
            </View>
          </ScrollView>
        </View>
      </View>
    </Modal>
  );
}

const styles = StyleSheet.create({
  fab: {
    position: 'absolute',
    bottom: 20,
    right: 20,
    backgroundColor: '#7c3aed',
    width: 56,
    height: 56,
    borderRadius: 28,
    justifyContent: 'center',
    alignItems: 'center',
    elevation: 8,
    shadowColor: '#000',
    shadowOffset: { width: 0, height: 4 },
    shadowOpacity: 0.3,
    shadowRadius: 8,
  },
  fabText: {
    color: '#fff',
    fontSize: 12,
    fontWeight: 'bold',
    marginTop: 2,
  },
  modalOverlay: {
    flex: 1,
    backgroundColor: 'rgba(0,0,0,0.5)',
    justifyContent: 'flex-end',
  },
  modalContent: {
    backgroundColor: '#fff',
    borderTopLeftRadius: 20,
    borderTopRightRadius: 20,
    maxHeight: '80%',
  },
  header: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
    padding: 16,
    borderBottomWidth: 1,
    borderBottomColor: '#e5e7eb',
  },
  headerLeft: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 8,
  },
  headerTitle: {
    fontSize: 18,
    fontWeight: 'bold',
    color: '#111827',
  },
  scrollView: {
    padding: 16,
  },
  errorBox: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 8,
    backgroundColor: '#fef2f2',
    borderWidth: 1,
    borderColor: '#fecaca',
    borderRadius: 8,
    padding: 12,
    marginBottom: 16,
  },
  errorText: {
    flex: 1,
    fontSize: 14,
    color: '#dc2626',
  },
  scenarioCard: {
    borderWidth: 1,
    borderColor: '#e5e7eb',
    borderRadius: 12,
    marginBottom: 12,
    overflow: 'hidden',
  },
  scenarioButton: {
    padding: 12,
  },
  scenarioHeader: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
  },
  scenarioName: {
    fontSize: 16,
    fontWeight: '600',
    color: '#374151',
  },
  scenarioDescription: {
    fontSize: 12,
    color: '#6b7280',
    marginTop: 4,
  },
  resultBox: {
    backgroundColor: '#f9fafb',
    padding: 12,
    borderTopWidth: 1,
    borderTopColor: '#e5e7eb',
  },
  resultDescription: {
    fontSize: 12,
    color: '#4b5563',
    marginBottom: 8,
  },
  resultsList: {
    gap: 8,
  },
  resultItem: {
    backgroundColor: '#fff',
    borderWidth: 1,
    borderColor: '#e5e7eb',
    borderRadius: 8,
    padding: 8,
  },
  resultItemHeader: {
    flexDirection: 'row',
    alignItems: 'center',
    gap: 6,
  },
  resultStatus: {
    fontSize: 12,
    fontWeight: '600',
    color: '#374151',
  },
  resultId: {
    fontSize: 10,
    color: '#9ca3af',
    marginLeft: 4,
  },
  resultError: {
    fontSize: 11,
    color: '#dc2626',
    marginTop: 4,
    marginLeft: 22,
  },
  raceResults: {
    flexDirection: 'row',
    gap: 8,
    marginTop: 8,
  },
  raceClient: {
    flex: 1,
    backgroundColor: '#fff',
    borderWidth: 1,
    borderColor: '#e5e7eb',
    borderRadius: 8,
    padding: 8,
  },
  raceClientTitle: {
    fontSize: 12,
    fontWeight: '600',
    color: '#374151',
    marginBottom: 4,
  },
  raceClientStatus: {
    fontSize: 11,
    color: '#6b7280',
  },
  footer: {
    marginTop: 16,
    paddingTop: 16,
    borderTopWidth: 1,
    borderTopColor: '#e5e7eb',
  },
  footerText: {
    fontSize: 11,
    color: '#9ca3af',
    marginBottom: 4,
  },
});
