import React from 'react';
import { gql } from '@apollo/client/core';
import { useQuery } from '@apollo/client/react';
import { 
  View, 
  Text, 
  FlatList, 
  TouchableOpacity, 
  StyleSheet, 
  ActivityIndicator 
} from 'react-native';
import { User, ChevronRight } from 'lucide-react-native';

const GET_PHYSICIANS = gql`
  query GetPhysicians {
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
  }
`;

type Physician = {
  id: string;
  _id: string;
  name: string;
  timezone: string;
};

type PhysiciansData = {
  doctrinePhysicians: {
    edges: Array<{
      node: Physician;
    }>;
  };
};

export default function PhysicianList({ onSelectPhysician }: { onSelectPhysician: (id: string) => void }) {
  const { loading, error, data } = useQuery<PhysiciansData>(GET_PHYSICIANS);

  if (loading) return (
    <View style={styles.center}>
      <ActivityIndicator size="large" color="#2563eb" />
      <Text style={styles.loadingText}>Loading physicians...</Text>
    </View>
  );

  if (error) return (
    <View style={styles.center}>
      <Text style={styles.errorText}>Error: {error.message}</Text>
    </View>
  );

  const physicians = data?.doctrinePhysicians.edges.map((edge) => edge.node) ?? [];

  return (
    <View style={styles.container}>
      <Text style={styles.title}>Select a Physician</Text>
      <FlatList
        data={physicians}
        keyExtractor={(item) => item.id}
        renderItem={({ item }) => (
          <TouchableOpacity 
            style={styles.card}
            onPress={() => onSelectPhysician(item._id)}
          >
            <View style={styles.iconContainer}>
              <User color="#2563eb" size={24} />
            </View>
            <View style={styles.info}>
              <Text style={styles.name}>{item.name}</Text>
              <Text style={styles.timezone}>{item.timezone}</Text>
            </View>
            <ChevronRight color="#9ca3af" size={20} />
          </TouchableOpacity>
        )}
      />
    </View>
  );
}

const styles = StyleSheet.create({
  container: {
    flex: 1,
    padding: 20,
    backgroundColor: '#f9fafb',
  },
  center: {
    flex: 1,
    justifyContent: 'center',
    alignItems: 'center',
  },
  title: {
    fontSize: 28,
    fontWeight: 'bold',
    marginBottom: 24,
    color: '#111827',
  },
  loadingText: {
    marginTop: 12,
    color: '#6b7280',
  },
  errorText: {
    color: '#ef4444',
    textAlign: 'center',
  },
  card: {
    flexDirection: 'row',
    alignItems: 'center',
    backgroundColor: '#fff',
    padding: 16,
    borderRadius: 12,
    marginBottom: 12,
    borderWidth: 1,
    borderColor: '#e5e7eb',
    shadowColor: '#000',
    shadowOffset: { width: 0, height: 1 },
    shadowOpacity: 0.05,
    shadowRadius: 2,
    elevation: 2,
  },
  iconContainer: {
    backgroundColor: '#dbeafe',
    padding: 10,
    borderRadius: 24,
    marginRight: 16,
  },
  info: {
    flex: 1,
  },
  name: {
    fontSize: 18,
    fontWeight: '600',
    color: '#111827',
  },
  timezone: {
    fontSize: 14,
    color: '#6b7280',
    marginTop: 2,
  },
});
