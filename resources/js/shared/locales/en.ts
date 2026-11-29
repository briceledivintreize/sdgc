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
            loading: 'Identifying your table…',
            youAreAt: 'You are at',
            checkTable: 'Please check this is your table before ordering.',
            testMode: 'TEST MODE — this QR code is for testing. No real order will be sent.',
            ordersPaused: 'Online ordering is not open yet in this establishment. Please ask the staff to order.',
            invalid: 'This QR code is not valid or no longer valid. Please ask the staff.',
            unavailable: 'This table is temporarily unavailable. Please ask the staff.',
            network: 'Cannot reach the establishment. Check your connection (Wi-Fi or mobile data) and try again.',
            retry: 'Try again',
            notAvailable: 'QR code access is not available yet. No order can be placed for now.',
        },
        tracking: {
            title: 'Order tracking',
            notAvailable: 'Order tracking is not available yet.',
        },
    },
};

export default en;
