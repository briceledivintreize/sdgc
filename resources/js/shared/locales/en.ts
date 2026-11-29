import type fr from './fr';

const en: typeof fr = {
    connection: {
        online: 'Online',
        degraded: 'Server unreachable',
        offline: 'Offline',
        lastContact: 'last contact at {time}',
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
    pro: {
        title: 'Staff area',
        foundations: 'Technical foundations are in place.',
        notAvailable: 'Staff sign-in and establishment management come in the next step.',
    },
};

export default en;
