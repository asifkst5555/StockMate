import axios from 'axios';
import axiosInterceptor from './axiosInterceptor';
import {environment} from './environment';
import {createBurstGuardedAdapter} from './requestBurstGuard';

const wampServer = environment.URL + '/api/';
const axiosApi = axios.create({
    baseURL: wampServer,
    timeout: 30000,
});

if (typeof axiosApi.defaults.adapter === 'function') {
    axiosApi.defaults.adapter = createBurstGuardedAdapter(axiosApi.defaults.adapter);
}

axiosInterceptor.setupInterceptors(axiosApi, true, false);
export default axiosApi;
