import React, { useState } from 'react';
import { 
  View, 
  Text, 
  FlatList, 
  TouchableOpacity, 
  StyleSheet, 
  ActivityIndicator,
  Modal,
  TextInput,
  Alert,
  Platform
} from 'react-native';
import { gql } from '@apollo/client/core';
import { useMutation, useQuery } from '@apollo/client/react';
import { ArrowLeft, Calendar as CalendarIcon, Clock } from 'lucide-react-native';
import { useRealtimeUpdates } from '../hooks/useRealtimeUpdates';
import SimulationPanel from './SimulationPanel';

const GET_PHYSICIAN_DETAILS = gql`
  query GetPhysicianDetails {
    doctrinePhysicians(first: 100) {
      edges {
        node {
          id
          _id
          name
          timezone
        }
      }
    }
    doctrineAppointmentSlots(first: 100) {
      edges {
        node {
          id
          _id
          physicianId
          startTime
          endTime
          status
          version
        }
      }
    }
  }
`;

const BOOK_APPOINTMENT = gql`
  mutation BookAppointment($input: BookAppointmentInput!) {
    bookAppointment(input: $input) {
      id
      slotId
      patientName
    }
  }
`;

type Physician = {
  id: string;
  _id: string;
  name: string;
  timezone: string;
};

type Slot = {
  id: string;
  _id: string;
  physicianId: string;
  startTime: string;
  endTime: string;
  status: string;
  version: number;
};

type PhysicianDetailsData = {
  doctrinePhysicians: {
    edges: Array<{
      node: Physician;
    }>;
  };
  doctrineAppointmentSlots: {
    edges: Array<{
      node: Slot;
    }>;
  };
};

type BookingMutationData = {
  bookAppointment: {
    id: string;
    slotId: string;
    patientName: string;
  };
};

export default function PhysicianCalendar({ physicianId, onBack }: { physicianId: string, onBack: () => void }) {
  const [selectedSlot, setSelectedSlot] = useState<Slot | null>(null);
  const [patientName, setPatientName] = useState('');
  const [patientEmail, setPatientEmail] = useState('');

  const { loading, error, data, refetch } = useQuery<PhysicianDetailsData>(GET_PHYSICIAN_DETAILS);

  const [bookAppointment, { loading: bookingLoading }] = useMutation(BOOK_APPOINTMENT);

  useRealtimeUpdates({
    physicianId,
    onEvent: () => refetch(),
    enabled: true,
  });

  if (loading) return (
    <View style={styles.center}>
      <ActivityIndicator size="large" color="#2563eb" />
    </View>
  );

  if (error) return (
    <View style={styles.center}>
      <Text style={styles.errorText}>Error: {error.message}</Text>
      <TouchableOpacity onPress={onBack} style={styles.backButton}>
        <Text style={styles.backButtonText}>Go Back</Text>
      </TouchableOpacity>
    </View>
  );

  if (!data) {
    return (
      <View style={styles.center}>
        <Text style={styles.errorText}>No calendar data found.</Text>
      </View>
    );
  }

  const physician = data.doctrinePhysicians.edges
    .map((edge) => edge.node)
    .find((item) => item._id === physicianId);

  if (!physician) {
    return (
      <View style={styles.center}>
        <Text style={styles.errorText}>Physician not found.</Text>
      </View>
    );
  }

  const slots = data.doctrineAppointmentSlots.edges
    .map((edge) => edge.node)
    .filter((slot) => slot.physicianId === physician._id);

  const handleBook = async () => {
    if (!selectedSlot) {
      return;
    }

    if (!patientName || !patientEmail) {
      Alert.alert('Error', 'Please fill in all fields');
      return;
    }

    try {
      const result = await bookAppointment({
        variables: {
          input: {
            physicianId: physician.id,
            slotId: selectedSlot._id,
            patientName,
            patientEmail,
            idempotencyKey: crypto.randomUUID(),
            expectedVersion: selectedSlot.version,
          },
        },
      });
      const data = result.data as BookingMutationData | undefined;
      if (data?.bookAppointment?.id) {
        setSelectedSlot(null);
        setPatientName('');
        setPatientEmail('');
        refetch();
        Alert.alert('Success', 'Appointment booked successfully!');
      }
    } catch (err: any) {
      const message = err.graphQLErrors?.[0]?.message ?? err.message;
      Alert.alert('Booking Failed', message);
    }
  };

  return (
    <View style={styles.container}>
      <TouchableOpacity onPress={onBack} style={styles.headerBack}>
        <ArrowLeft color="#2563eb" size={24} />
        <Text style={styles.headerBackText}>Physicians</Text>
      </TouchableOpacity>

      <View style={styles.physicianCard}>
        <View style={styles.physicianIcon}>
          <CalendarIcon color="#2563eb" size={32} />
        </View>
        <View>
          <Text style={styles.physicianName}>{physician.name}</Text>
          <Text style={styles.physicianTimezone}>{physician.timezone}</Text>
        </View>
      </View>

      <Text style={styles.sectionTitle}>Available Slots</Text>
      
      <FlatList
        data={slots}
        numColumns={2}
        keyExtractor={(item) => item.id}
        renderItem={({ item }) => (
          <TouchableOpacity
            disabled={item.status !== 'free'}
            onPress={() => setSelectedSlot(item)}
            style={[
              styles.slotCard,
              item.status !== 'free' && styles.slotDisabled
            ]}
          >
            <View style={styles.slotTime}>
              <Clock size={16} color={item.status === 'free' ? '#374151' : '#9ca3af'} />
              <Text style={[
                styles.slotTimeText,
                item.status !== 'free' && styles.textDisabled
              ]}>
                {new Date(item.startTime).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })}
              </Text>
            </View>
            <Text style={[
              styles.slotStatus,
              item.status === 'free' ? styles.statusFree : styles.statusBooked
            ]}>
              {item.status.toUpperCase()}
            </Text>
          </TouchableOpacity>
        )}
        ListEmptyComponent={
          <Text style={styles.emptyText}>No slots available for today.</Text>
        }
      />

      <Modal
        visible={!!selectedSlot}
        animationType="slide"
        transparent={true}
      >
        <View style={styles.modalOverlay}>
          <View style={styles.modalContent}>
            <Text style={styles.modalTitle}>Book Appointment</Text>
            {selectedSlot && (
              <Text style={styles.modalSubtitle}>
                {new Date(selectedSlot.startTime).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' })} with {physician.name}
              </Text>
            )}

            <Text style={styles.label}>Patient Name</Text>
            <TextInput
              style={styles.input}
              value={patientName}
              onChangeText={setPatientName}
              placeholder="Full Name"
            />

            <Text style={styles.label}>Email Address</Text>
            <TextInput
              style={styles.input}
              value={patientEmail}
              onChangeText={setPatientEmail}
              placeholder="email@example.com"
              keyboardType="email-address"
              autoCapitalize="none"
            />

            <View style={styles.modalButtons}>
              <TouchableOpacity 
                style={[styles.modalButton, styles.buttonSecondary]}
                onPress={() => setSelectedSlot(null)}
              >
                <Text style={styles.buttonTextSecondary}>Cancel</Text>
              </TouchableOpacity>
              <TouchableOpacity 
                style={[styles.modalButton, styles.buttonPrimary]}
                onPress={handleBook}
                disabled={bookingLoading}
              >
                {bookingLoading ? (
                  <ActivityIndicator color="#fff" size="small" />
                ) : (
                  <Text style={styles.buttonTextPrimary}>Confirm</Text>
                )}
              </TouchableOpacity>
            </View>
          </View>
        </View>
      </Modal>

      <SimulationPanel physicianId={physicianId} slotId={selectedSlot?._id} />
    </View>
  );
}

const styles = StyleSheet.create({
  container: {
    flex: 1,
    backgroundColor: '#f9fafb',
    padding: 20,
  },
  center: {
    flex: 1,
    justifyContent: 'center',
    alignItems: 'center',
  },
  headerBack: {
    flexDirection: 'row',
    alignItems: 'center',
    marginBottom: 20,
  },
  headerBackText: {
    marginLeft: 8,
    fontSize: 16,
    color: '#2563eb',
    fontWeight: '600',
  },
  physicianCard: {
    flexDirection: 'row',
    alignItems: 'center',
    backgroundColor: '#fff',
    padding: 20,
    borderRadius: 16,
    borderWidth: 1,
    borderColor: '#e5e7eb',
    marginBottom: 24,
  },
  physicianIcon: {
    backgroundColor: '#dbeafe',
    padding: 12,
    borderRadius: 12,
    marginRight: 16,
  },
  physicianName: {
    fontSize: 20,
    fontWeight: 'bold',
    color: '#111827',
  },
  physicianTimezone: {
    fontSize: 14,
    color: '#6b7280',
  },
  sectionTitle: {
    fontSize: 18,
    fontWeight: '700',
    color: '#374151',
    marginBottom: 16,
  },
  slotCard: {
    flex: 1,
    backgroundColor: '#fff',
    padding: 16,
    margin: 4,
    borderRadius: 12,
    borderWidth: 1,
    borderColor: '#e5e7eb',
    alignItems: 'center',
  },
  slotDisabled: {
    backgroundColor: '#f3f4f6',
    borderColor: '#f3f4f6',
    opacity: 0.6,
  },
  slotTime: {
    flexDirection: 'row',
    alignItems: 'center',
    marginBottom: 8,
  },
  slotTimeText: {
    marginLeft: 6,
    fontSize: 16,
    fontWeight: '600',
    color: '#111827',
  },
  textDisabled: {
    color: '#9ca3af',
  },
  slotStatus: {
    fontSize: 10,
    fontWeight: 'bold',
    paddingHorizontal: 8,
    paddingVertical: 4,
    borderRadius: 12,
  },
  statusFree: {
    backgroundColor: '#dcfce7',
    color: '#15803d',
  },
  statusBooked: {
    backgroundColor: '#fee2e2',
    color: '#b91c1c',
  },
  emptyText: {
    textAlign: 'center',
    color: '#6b7280',
    fontStyle: 'italic',
    marginTop: 20,
  },
  backButton: {
    marginTop: 20,
    padding: 10,
    backgroundColor: '#2563eb',
    borderRadius: 8,
  },
  backButtonText: {
    color: '#fff',
  },
  errorText: {
    color: '#ef4444',
    textAlign: 'center',
  },
  modalOverlay: {
    flex: 1,
    backgroundColor: 'rgba(0,0,0,0.5)',
    justifyContent: 'center',
    padding: 20,
  },
  modalContent: {
    backgroundColor: '#fff',
    borderRadius: 20,
    padding: 24,
    shadowColor: '#000',
    shadowOffset: { width: 0, height: 4 },
    shadowOpacity: 0.1,
    shadowRadius: 10,
    elevation: 10,
  },
  modalTitle: {
    fontSize: 22,
    fontWeight: 'bold',
    marginBottom: 8,
    color: '#111827',
  },
  modalSubtitle: {
    fontSize: 14,
    color: '#6b7280',
    marginBottom: 24,
  },
  label: {
    fontSize: 14,
    fontWeight: '600',
    color: '#374151',
    marginBottom: 8,
  },
  input: {
    borderWidth: 1,
    borderColor: '#d1d5db',
    borderRadius: 8,
    padding: 12,
    fontSize: 16,
    marginBottom: 20,
  },
  modalButtons: {
    flexDirection: 'row',
    gap: 12,
  },
  modalButton: {
    flex: 1,
    padding: 14,
    borderRadius: 8,
    alignItems: 'center',
  },
  buttonPrimary: {
    backgroundColor: '#2563eb',
  },
  buttonSecondary: {
    backgroundColor: '#fff',
    borderWidth: 1,
    borderColor: '#d1d5db',
  },
  buttonTextPrimary: {
    color: '#fff',
    fontWeight: 'bold',
  },
  buttonTextSecondary: {
    color: '#374151',
    fontWeight: 'bold',
  },
});
