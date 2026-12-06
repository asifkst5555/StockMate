import axios from 'axios';
import axiosInterceptor from './axiosInterceptor';
import {environment} from './environment';

const wampServer = environment.URL + '/api/';
const axiosApi = axios.create({
    baseURL: wampServer,
    timeout: 30000,
});

axiosInterceptor.setupInterceptors(axiosApi, true, false);
export default axiosApi;
