import { ApolloClient, InMemoryCache } from '@apollo/client/core';
import { HttpLink } from '@apollo/client/link/http';
import { Platform } from 'react-native';

// For Android emulator, 10.0.2.2 points to host machine
// For iOS/Physical devices, you need your host IP
const getBackendUri = () => {
  if (Platform.OS === 'android') {
    return 'http://10.0.2.2:8082/api/graphql';
  }
  return 'http://localhost:8082/api/graphql';
};

const client = new ApolloClient({
  link: new HttpLink({ uri: getBackendUri() }),
  cache: new InMemoryCache(),
});

export default client;
