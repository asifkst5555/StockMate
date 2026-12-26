module.exports = {
    use: jest.fn(),
    init: () => ({
        setOption: jest.fn(),
        resize: jest.fn(),
        dispose: jest.fn(),
        on: jest.fn(),
        off: jest.fn(),
    }),
};
