import React, { useState } from 'react';
import { StatusBar } from 'expo-status-bar';
import { StyleSheet, View, SafeAreaView } from 'react-native';
import { ApolloProvider } from '@apollo/client/react';
import client from './src/apollo-client';
import PhysicianList from './src/components/PhysicianList';
import PhysicianCalendar from './src/components/PhysicianCalendar';

export default function App() {
  const [selectedPhysicianId, setSelectedPhysicianId] = useState<string | null>(null);

  return (
    <ApolloProvider client={client}>
      <SafeAreaView style={styles.container}>
        <StatusBar style="auto" />
        <View style={styles.content}>
          {selectedPhysicianId ? (
            <PhysicianCalendar 
              physicianId={selectedPhysicianId} 
              onBack={() => setSelectedPhysicianId(null)} 
            />
          ) : (
            <PhysicianList 
              onSelectPhysician={(id) => setSelectedPhysicianId(id)} 
            />
          )}
        </View>
      </SafeAreaView>
    </ApolloProvider>
  );
}

const styles = StyleSheet.create({
  container: {
    flex: 1,
    backgroundColor: '#fff',
  },
  content: {
    flex: 1,
  },
});
