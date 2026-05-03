import { ApolloClient, InMemoryCache } from '@apollo/client/core';
import { HttpLink } from '@apollo/client/link/http';

const client = new ApolloClient({
  link: new HttpLink({ uri: 'http://localhost:8082/api/graphql' }),
  cache: new InMemoryCache(),
});

export default client;
