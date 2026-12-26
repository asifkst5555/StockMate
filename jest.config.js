module.exports = {
    rootDir: '.',
    roots: ['<rootDir>/resources/pos/src'],
    testMatch: [
        '<rootDir>/resources/pos/src/**/__tests__/**/*.{js,jsx,ts,tsx}',
        '<rootDir>/resources/pos/src/**/*.{spec,test}.{js,jsx,ts,tsx}',
    ],
    setupFilesAfterEnv: ['<rootDir>/resources/pos/src/setupTests.js'],
    testEnvironment: 'jsdom',
    transform: {
        '^.+\\.(js|jsx)$': 'babel-jest',
    },
    transformIgnorePatterns: [
        '/node_modules/(?!echarts|zrender)/',
    ],
    moduleNameMapper: {
        '\\.(css|less|scss|sass)$': 'identity-obj-proxy',
        '\\.(png|jpe?g|gif|svg|webp|ico|mp3|mp4|woff2?|ttf|eot)$': '<rootDir>/tests/__mocks__/fileMock.js',
        '^echarts(/.*)?$': '<rootDir>/tests/__mocks__/echartsMock.js',
        '^echarts-for-react$': '<rootDir>/tests/__mocks__/echartsReactMock.js',
    },
};
