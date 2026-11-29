import type fr from './fr';

const en: typeof fr = {
    connection: {
        online: 'Online',
        degraded: 'Server unreachable',
        offline: 'Offline',
        lastContact: 'last contact at {time}',
    },
    errors: {
        network: 'The server is unreachable: nothing was saved. Check the connection and try again.',
        unexpected: 'An unexpected error occurred. Please try again.',
    },
    common: {
        save: 'Save',
        cancel: 'Cancel',
        loading: 'Loading…',
        optional: 'optional',
        copy: 'Copy',
        copied: 'Copied',
        back: 'Back',
        loadMore: 'Show more',
        none: '—',
    },
    client: {
        qr: {
            title: 'Welcome',
            notAvailable: 'QR code access is not available yet. No order can be placed for now.',
        },
        tracking: {
            title: 'Order tracking',
            notAvailable: 'Order tracking is not available yet.',
        },
    },
};

export default en;
