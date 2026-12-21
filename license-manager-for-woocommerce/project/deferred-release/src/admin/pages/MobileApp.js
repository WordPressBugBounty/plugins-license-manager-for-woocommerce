import React, { useEffect, useRef, useState } from 'react';
import QRCode from 'qrcode';
import {
    Alert,
    Box,
    Button,
    Chip,
    Dialog,
    DialogContent,
    DialogTitle,
    Divider,
    IconButton,
    Menu,
    MenuItem,
    Skeleton,
    Stack,
    Typography,
} from '@mui/material';
import {
    AccessTime as TimeIcon,
    Android as AndroidIcon,
    Apple as AppleIcon,
    ChatBubbleOutline as ChatIcon,
    CheckCircle as CheckCircleIcon,
    Close as CloseIcon,
    DeleteOutline as DeleteIcon,
    Extension as PluginIcon,
    Group as GroupIcon,
    HeadsetMic as HeadsetIcon,
    HelpOutline as HelpIcon,
    Key as KeyIcon,
    Language as GlobeIcon,
    Layers as LayersIcon,
    Lock as LockIcon,
    MenuBook as DocsIcon,
    MoreHoriz as MoreIcon,
    Person as PersonIcon,
    PhoneIphone as PhoneIcon,
    QrCode2 as QrCodeIcon,
    Refresh as RefreshIcon,
    Settings as SettingsIcon,
} from '@mui/icons-material';
import { handleApiCall } from '../hooks/useApi';
import mobileAppBanner from '../assets/mobile-app-banner.png';
import { motion } from 'framer-motion';

const PLAY_STORE_URL = 'https://play.google.com/store/search?q=License%20Manager&c=apps';
const APP_STORE_URL = 'https://apps.apple.com/search?term=License%20Manager';
const DOCS_URL = 'https://licensemanager.at/documentation/getting-started/introduction/?utm_source=plugin&utm_medium=mobile_app&utm_campaign=docs';
const SUPPORT_URL = 'https://objectsws.atlassian.net/servicedesk/customer/portal/26/group/74/create/274';
const QR_TTL_MS = 5 * 60 * 1000;
const TITLE = '#24165A';
const MUTED = '#8B93A7';
const BLUE = '#2F6BFF';

const getManageApiKeyUrl = () => {
    const ajaxUrl = typeof window !== 'undefined' ? window.lmfwcAdmin?.ajaxUrl : '';
    const adminUrl = ajaxUrl ? ajaxUrl.replace('admin-ajax.php', '') : '/wp-admin/';
    return `${adminUrl}admin.php?page=wc-settings&tab=lmfwc_settings&section=rest_api`;
};

const formatCountdown = (ms) => {
    const total = Math.max(0, Math.ceil(ms / 1000));
    const minutes = String(Math.floor(total / 60)).padStart(2, '0');
    const seconds = String(total % 60).padStart(2, '0');
    return `${minutes}:${seconds}`;
};

const QR_ITEMS = [
    { icon: GlobeIcon, label: 'Your site URL' },
    { icon: KeyIcon, label: 'Consumer Key (REST API)' },
    { icon: LockIcon, label: 'Consumer Secret (REST API)' },
    { icon: PluginIcon, label: 'Plugin Plan (Free or Pro)' },
    { icon: PersonIcon, label: 'Your Email Address' },
    { icon: GroupIcon, label: 'Your Username' },
];

const HOW_IT_WORKS_STEPS = [
    'Download the License Manager app from Google Play or the App Store.',
    'Generate a QR code on this page.',
    'Open the app and scan the QR code.',
    'Your site connects securely so you can manage licenses on the go.',
];

const pad2 = (value) => String(value).padStart(2, '0');

const parseLastSeen = (value) => {
    if (!value) {
        return null;
    }

    const parsed = new Date(String(value).includes('T') ? value : `${String(value).replace(' ', 'T')}Z`);
    return Number.isNaN(parsed.getTime()) ? null : parsed;
};

const formatLastSeenDate = (date) => `${pad2(date.getDate())}/${pad2(date.getMonth() + 1)}/${date.getFullYear()}`;
const formatLastSeenTime = (date) => `${pad2(date.getHours())}:${pad2(date.getMinutes())}:${pad2(date.getSeconds())}`;

const getDevicePlatform = (device) => {
    const haystack = `${device.platform || ''} ${device.os || ''} ${device.name || ''}`.toLowerCase();
    if (haystack.includes('android')) {
        return 'android';
    }
    if (haystack.includes('ios') || haystack.includes('iphone') || haystack.includes('ipad')) {
        return 'ios';
    }
    return 'unknown';
};

const DeviceStat = ({ icon: StatIcon, label, value, extra }) => (
    <Stack direction="row" spacing={1} alignItems="center" sx={{ minWidth: 0 }}>
        <Box
            sx={{
                width: 36,
                height: 36,
                borderRadius: label === 'Last Seen' ? '50%' : '10px',
                bgcolor: '#F3EEFF',
                color: '#6D3EF7',
                display: 'grid',
                placeItems: 'center',
                flexShrink: 0,
            }}
        >
            <StatIcon sx={{ fontSize: 18 }} />
        </Box>
        <Box sx={{ minWidth: 0 }}>
            <Typography sx={{ fontSize: 11, color: MUTED, fontWeight: 600, lineHeight: 1.2 }}>
                {label}
            </Typography>
            <Typography
                sx={{
                    fontSize: 13.5,
                    color: TITLE,
                    fontWeight: 800,
                    lineHeight: 1.3,
                    whiteSpace: extra ? 'normal' : 'nowrap',
                    overflow: extra ? 'visible' : 'hidden',
                    textOverflow: extra ? 'clip' : 'ellipsis',
                }}
            >
                {value}
                {extra ? (
                    <>
                        <br />
                        {extra}
                    </>
                ) : null}
            </Typography>
        </Box>
    </Stack>
);

const ConnectedDeviceCard = ({ device, index, onRemove, isRemoving }) => {
    const [menuAnchor, setMenuAnchor] = useState(null);
    const platform = getDevicePlatform(device);
    const name = device.name || device.model || `Device ${index + 1}`;
    const osLabel = [device.platform || device.os, device.os_version].filter(Boolean).join(' ');
    const appVersion = device.app_version ? `v${device.app_version}` : '';
    const lastSeen = parseLastSeen(device.last_seen);
    const lastSeenDate = lastSeen ? formatLastSeenDate(lastSeen) : '';
    const lastSeenTime = lastSeen ? formatLastSeenTime(lastSeen) : '';
    const PlatformIcon = platform === 'android' ? AndroidIcon : platform === 'ios' ? AppleIcon : PhoneIcon;
    const platformLabel = platform === 'android' ? 'Android' : platform === 'ios' ? 'iOS' : '';
    const iconWrap = platform === 'android'
        ? { bgcolor: '#E8F8F0', color: '#3DDC84' }
        : platform === 'ios'
            ? { bgcolor: '#F3F4F6', color: '#111827' }
            : { bgcolor: '#EDE7FF', color: '#6D3EF7' };

    const subtitle = [
        osLabel,
        appVersion ? `App ${appVersion}` : '',
        lastSeenDate ? `Last seen ${lastSeenDate}, ${lastSeenTime}` : '',
    ].filter(Boolean).join(' · ');

    const closeMenu = () => setMenuAnchor(null);

    return (
        <Box
            sx={{
                px: { xs: 1.5, md: 2 },
                py: 1.75,
                borderRadius: '22px',
                bgcolor: '#FFFFFF',
                border: '1px solid #E8ECF4',
                boxShadow: '0 10px 28px rgba(36, 22, 90, 0.05)',
            }}
        >
            <Stack
                direction={{ xs: 'column', lg: 'row' }}
                spacing={{ xs: 1.5, lg: 2.5 }}
                alignItems={{ xs: 'stretch', lg: 'center' }}
            >
                <Stack direction="row" spacing={1.5} alignItems="center" sx={{ flex: 1.2, minWidth: 0 }}>
                    <Box
                        sx={{
                            width: 54,
                            height: 54,
                            borderRadius: '50%',
                            display: 'grid',
                            placeItems: 'center',
                            flexShrink: 0,
                            ...iconWrap,
                        }}
                    >
                        <PlatformIcon sx={{ fontSize: 28 }} />
                    </Box>

                    <Box sx={{ minWidth: 0 }}>
                        <Stack direction="row" spacing={1} alignItems="center" flexWrap="wrap" useFlexGap>
                            <Typography sx={{ fontWeight: 800, fontSize: 16, color: TITLE, lineHeight: 1.2 }}>
                                {name}
                            </Typography>
                            {platformLabel ? (
                                <Chip
                                    icon={(
                                        <PlatformIcon
                                            sx={{ fontSize: '13px !important', color: platform === 'ios' ? '#111827 !important' : '#16A34A !important' }}
                                        />
                                    )}
                                    label={platformLabel}
                                    size="small"
                                    sx={{
                                        height: 22,
                                        bgcolor: platform === 'ios' ? '#F3F4F6' : '#E7F8EE',
                                        color: platform === 'ios' ? '#111827' : '#16A34A',
                                        fontWeight: 800,
                                        fontSize: 11,
                                        '& .MuiChip-icon': { ml: 0.6 },
                                        '& .MuiChip-label': { px: 0.7 },
                                    }}
                                />
                            ) : null}
                        </Stack>
                        {subtitle ? (
                            <Typography sx={{ mt: 0.45, fontSize: 12.5, color: MUTED, fontWeight: 500 }}>
                                {subtitle}
                            </Typography>
                        ) : null}
                    </Box>
                </Stack>

                <Stack
                    direction="row"
                    divider={<Divider orientation="vertical" flexItem sx={{ borderColor: '#ECEFF5', my: 0.5 }} />}
                    spacing={2}
                    sx={{ flex: 1.4, minWidth: 0 }}
                >
                    <DeviceStat icon={PhoneIcon} label="Device" value={name} />
                    <DeviceStat icon={LayersIcon} label="App Version" value={appVersion || '—'} />
                    <DeviceStat
                        icon={TimeIcon}
                        label="Last Seen"
                        value={lastSeenDate || '—'}
                        extra={lastSeenTime}
                    />
                </Stack>

                <Stack direction="row" spacing={1} alignItems="center" justifyContent="flex-end" sx={{ flexShrink: 0 }}>
                    <Box
                        sx={{
                            display: 'inline-flex',
                            alignItems: 'center',
                            gap: 0.75,
                            px: 1.5,
                            py: 0.7,
                            borderRadius: '999px',
                            bgcolor: '#E7F8EE',
                            color: '#16A34A',
                            fontWeight: 800,
                            fontSize: 13,
                            whiteSpace: 'nowrap',
                        }}
                    >
                        <Box sx={{ width: 8, height: 8, borderRadius: '50%', bgcolor: '#22C55E' }} />
                        Active
                    </Box>
                    <IconButton
                        size="small"
                        onClick={(event) => setMenuAnchor(event.currentTarget)}
                        disabled={isRemoving}
                        sx={{ color: MUTED }}
                    >
                        {isRemoving ? <Skeleton variant="circular" width={16} height={16} /> : <MoreIcon />}
                    </IconButton>
                    <Menu
                        anchorEl={menuAnchor}
                        open={Boolean(menuAnchor)}
                        onClose={closeMenu}
                        anchorOrigin={{ vertical: 'bottom', horizontal: 'right' }}
                        transformOrigin={{ vertical: 'top', horizontal: 'right' }}
                    >
                        <MenuItem
                            onClick={() => {
                                closeMenu();
                                onRemove?.(device);
                            }}
                            sx={{ color: '#E11D48', fontWeight: 700, fontSize: 13 }}
                        >
                            <DeleteIcon sx={{ fontSize: 18, mr: 1 }} />
                            Remove device
                        </MenuItem>
                    </Menu>
                </Stack>
            </Stack>
        </Box>
    );
};

const DeviceCardSkeleton = () => (
    <Box
        sx={{
            px: { xs: 1.5, md: 2 },
            py: 1.75,
            borderRadius: '22px',
            bgcolor: '#FFFFFF',
            border: '1px solid #E8ECF4',
        }}
    >
        <Stack direction={{ xs: 'column', lg: 'row' }} spacing={{ xs: 1.5, lg: 2.5 }} alignItems={{ xs: 'stretch', lg: 'center' }}>
            <Stack direction="row" spacing={1.5} alignItems="center" sx={{ flex: 1.2, minWidth: 0 }}>
                <Skeleton variant="circular" width={54} height={54} />
                <Box sx={{ flex: 1, minWidth: 0 }}>
                    <Stack direction="row" spacing={1} alignItems="center">
                        <Skeleton variant="text" width={168} height={22} />
                        <Skeleton variant="rounded" width={72} height={22} sx={{ borderRadius: '999px' }} />
                    </Stack>
                    <Skeleton variant="text" width={240} height={16} />
                </Box>
            </Stack>
            <Stack direction="row" spacing={2} sx={{ flex: 1.4, minWidth: 0 }}>
                {[1, 2, 3].map((item) => (
                    <Stack key={item} direction="row" spacing={1} alignItems="center">
                        <Skeleton variant="rounded" width={36} height={36} sx={{ borderRadius: '10px' }} />
                        <Box>
                            <Skeleton variant="text" width={64} height={12} />
                            <Skeleton variant="text" width={88} height={16} />
                        </Box>
                    </Stack>
                ))}
            </Stack>
            <Skeleton variant="rounded" width={84} height={32} sx={{ borderRadius: '999px', flexShrink: 0 }} />
        </Stack>
    </Box>
);

const ApiKeyStatusSkeleton = () => (
    <Box
        sx={{
            mt: 1.25,
            p: 1.5,
            borderRadius: '14px',
            bgcolor: '#F4F6FB',
        }}
    >
        <Stack direction="row" spacing={1.25} alignItems="center" justifyContent="space-between">
            <Stack direction="row" spacing={1.25} alignItems="center">
                <Skeleton variant="circular" width={22} height={22} />
                <Box>
                    <Skeleton variant="text" width={150} height={18} />
                    <Skeleton variant="text" width={210} height={14} />
                </Box>
            </Stack>
            <Skeleton variant="rounded" width={132} height={32} sx={{ borderRadius: '999px', flexShrink: 0 }} />
        </Stack>
    </Box>
);

const MobileApp = () => {
    const [status, setStatus] = useState(null);
    const [qrCode, setQrCode] = useState('');
    const [expiresAt, setExpiresAt] = useState(0);
    const [now, setNow] = useState(Date.now());
    const [isLoading, setIsLoading] = useState(true);
    const [isRefreshing, setIsRefreshing] = useState(false);
    const [isGenerating, setIsGenerating] = useState(false);
    const [error, setError] = useState('');
    const [howItWorksOpen, setHowItWorksOpen] = useState(false);
    const [removingId, setRemovingId] = useState('');
    const devices = Array.isArray(status?.devices) ? status.devices : [];
    const isPollingRef = useRef(false);
    const loadStatusRef = useRef(null);

    const remainingMs = expiresAt ? expiresAt - now : 0;
    const qrExpired = Boolean(expiresAt) && remainingMs <= 0;
    const showQr = Boolean(qrCode) && !qrExpired;

    const loadStatus = async ({ silent = false, poll = false } = {}) => {
        if (!poll) {
            if (silent) {
                setIsRefreshing(true);
            } else {
                setIsLoading(true);
            }
            setError('');
        }

        try {
            const response = await handleApiCall('mobile-app/status');
            setStatus(response.data || null);
        } catch (requestError) {
            if (!poll) {
                setError(requestError.message || 'Unable to load mobile app pairing details.');
            }
        } finally {
            if (!poll) {
                setIsLoading(false);
                setIsRefreshing(false);
            }
        }
    };

    loadStatusRef.current = loadStatus;

    useEffect(() => {
        loadStatus();
    }, []);

    useEffect(() => {
        if (!expiresAt) {
            return undefined;
        }

        const timer = window.setInterval(() => {
            setNow(Date.now());
        }, 250);

        return () => window.clearInterval(timer);
    }, [expiresAt]);

    useEffect(() => {
        if (!showQr) {
            return undefined;
        }

        const pollDevices = async () => {
            if (isPollingRef.current) {
                return;
            }

            isPollingRef.current = true;
            try {
                await loadStatusRef.current({ poll: true });
            } finally {
                isPollingRef.current = false;
            }
        };

        const poller = window.setInterval(pollDevices, 2000);

        return () => window.clearInterval(poller);
    }, [showQr]);

    useEffect(() => {
        if (qrExpired) {
            setQrCode('');
            setExpiresAt(0);
            loadStatus({ silent: true });
        }
    }, [qrExpired]);

    const generateQrCode = async () => {
        setIsGenerating(true);
        setError('');

        try {
            const response = await handleApiCall('mobile-app/pairing', 'POST');
            const payload = response.data?.qr_payload;

            if (!payload) {
                throw new Error('The pairing QR code could not be generated.');
            }

            const image = await QRCode.toDataURL(JSON.stringify(payload), {
                width: 320,
                margin: 1,
                errorCorrectionLevel: 'M',
                color: {
                    dark: '#111827',
                    light: '#FFFFFF',
                },
            });

            setQrCode(image);
            setExpiresAt(Date.now() + QR_TTL_MS);
            setNow(Date.now());
            await loadStatus({ silent: true });
        } catch (requestError) {
            setError(requestError.message || 'Unable to generate the pairing QR code.');
        } finally {
            setIsGenerating(false);
        }
    };

    const removeDevice = async (device) => {
        if (!device?.id) {
            return;
        }

        setRemovingId(device.id);
        setError('');

        try {
            await handleApiCall(`mobile-app/devices/${encodeURIComponent(device.id)}`, 'DELETE');
            await loadStatus({ silent: true });
        } catch (requestError) {
            setError(requestError.message || 'Unable to remove this device.');
        } finally {
            setRemovingId('');
        }
    };

    return (
        <Box
            component={motion.div}
            initial={{ opacity: 0, y: 20 }}
            animate={{ opacity: 1, y: 0 }}
            transition={{ duration: 0.3 }}
            sx={{ width: '100%', maxWidth: 1180, mx: 'auto' }}
        >
            <Stack spacing={3}>
                <Box
                    sx={{
                        position: 'relative',
                        borderRadius: 3,
                        overflow: 'hidden',
                        bgcolor: '#FFFFFF',
                        border: '1px solid #ECE8FF',
                        boxShadow: '0 10px 30px rgba(91, 70, 180, 0.08)',
                    }}
                >
                    <Box
                        component="img"
                        src={mobileAppBanner}
                        alt="License Manager Mobile App. Manage your software licenses on the go."
                        sx={{ width: '100%', height: 'auto', display: 'block' }}
                    />
                    <Box
                        component="a"
                        href={PLAY_STORE_URL}
                        target="_blank"
                        rel="noopener noreferrer"
                        aria-label="Get it on Google Play"
                        sx={{
                            position: 'absolute',
                            left: '3.3%',
                            bottom: '12.5%',
                            width: '16.8%',
                            height: '16.5%',
                            borderRadius: 1.5,
                        }}
                    />
                    <Box
                        component="a"
                        href={APP_STORE_URL}
                        target="_blank"
                        rel="noopener noreferrer"
                        aria-label="Download on the App Store"
                        sx={{
                            position: 'absolute',
                            left: '21.2%',
                            bottom: '12.5%',
                            width: '16.8%',
                            height: '16.5%',
                            borderRadius: 1.5,
                        }}
                    />
                </Box>

                {error && <Alert severity="error" onClose={() => setError('')}>{error}</Alert>}

                <Box
                    sx={{
                        p: { xs: 2, md: 3 },
                        borderRadius: '20px',
                        bgcolor: '#FFFFFF',
                        border: '1px solid #E8ECF4',
                    }}
                >
                    <Stack direction={{ xs: 'column', lg: 'row' }} spacing={{ xs: 3, lg: 4 }} alignItems="stretch">
                        <Box sx={{ flex: 1, minWidth: 0 }}>
                            <Stack direction="row" alignItems="flex-start" justifyContent="space-between" spacing={2}>
                                <Stack direction="row" spacing={1.5} alignItems="center">
                                    <Box
                                        sx={{
                                            width: 46,
                                            height: 46,
                                            borderRadius: '14px',
                                            display: 'grid',
                                            placeItems: 'center',
                                            bgcolor: '#EDE7FF',
                                            color: '#6D3EF7',
                                            flexShrink: 0,
                                        }}
                                    >
                                        <PhoneIcon sx={{ fontSize: 24 }} />
                                    </Box>
                                    <Box>
                                        <Typography sx={{ fontWeight: 800, fontSize: { xs: 20, md: 22 }, color: TITLE, lineHeight: 1.2 }}>
                                            Connect Your Mobile App
                                        </Typography>
                                        <Typography sx={{ mt: 0.4, fontSize: 13.5, color: MUTED }}>
                                            Scan the QR code with your mobile app to securely connect your site.
                                        </Typography>
                                    </Box>
                                </Stack>

                                <Button
                                    onClick={() => setHowItWorksOpen(true)}
                                    startIcon={<HelpIcon sx={{ fontSize: 16 }} />}
                                    sx={{
                                        flexShrink: 0,
                                        textTransform: 'none',
                                        fontWeight: 700,
                                        fontSize: 13,
                                        color: '#6D3EF7',
                                        border: '1.5px solid #D9CFFF',
                                        borderRadius: '999px',
                                        px: 1.75,
                                        py: 0.6,
                                        bgcolor: '#FFFFFF',
                                        whiteSpace: 'nowrap',
                                        '&:hover': { bgcolor: '#F7F4FF', borderColor: '#C7B8FF' },
                                    }}
                                >
                                    How it works?
                                </Button>
                            </Stack>

                            <Box
                                sx={{
                                    mt: 2.5,
                                    p: 1.75,
                                    borderRadius: '14px',
                                    bgcolor: '#EEF4FF',
                                }}
                            >
                                <Stack direction="row" spacing={1.25} alignItems="flex-start">
                                    <KeyIcon sx={{ mt: 0.15, color: BLUE, fontSize: 20 }} />
                                    <Box>
                                        <Typography sx={{ fontWeight: 800, fontSize: 14.5, color: TITLE }}>REST API Key Required</Typography>
                                        <Typography sx={{ mt: 0.35, fontSize: 13, color: MUTED, lineHeight: 1.5 }}>
                                            A WordPress REST API key is required to connect the mobile app. This key allows secure access to your site and license data.
                                        </Typography>
                                    </Box>
                                </Stack>
                            </Box>

                            {isLoading ? (
                                <ApiKeyStatusSkeleton />
                            ) : status?.has_api_key ? (
                                <Box
                                    sx={{
                                        mt: 1.25,
                                        p: 1.5,
                                        borderRadius: '14px',
                                        bgcolor: '#E7F8EE',
                                    }}
                                >
                                    <Stack direction="row" spacing={1.25} alignItems="center" justifyContent="space-between">
                                        <Stack direction="row" spacing={1.25} alignItems="center">
                                            <CheckCircleIcon sx={{ color: '#22C55E', fontSize: 22 }} />
                                            <Box>
                                                <Typography sx={{ fontWeight: 800, fontSize: 14.5, color: TITLE }}>REST API Key Found</Typography>
                                                <Typography sx={{ fontSize: 13, color: MUTED }}>Your REST API key is ready to use.</Typography>
                                            </Box>
                                        </Stack>
                                        <Button
                                            href={getManageApiKeyUrl()}
                                            startIcon={<SettingsIcon sx={{ fontSize: 16 }} />}
                                            sx={{
                                                flexShrink: 0,
                                                textTransform: 'none',
                                                fontWeight: 800,
                                                fontSize: 13,
                                                color: '#16A34A',
                                                border: '1.5px solid #86EFAC',
                                                borderRadius: '999px',
                                                px: 1.75,
                                                py: 0.55,
                                                bgcolor: '#FFFFFF',
                                                whiteSpace: 'nowrap',
                                                '&:hover': { bgcolor: '#F0FDF4', borderColor: '#4ADE80' },
                                            }}
                                        >
                                            Manage API Key
                                        </Button>
                                    </Stack>
                                </Box>
                            ) : null}

                            <Typography sx={{ mt: 2.5, mb: 1.25, fontWeight: 800, fontSize: 15, color: TITLE }}>
                                What will be included in the QR code?
                            </Typography>

                            <Box
                                sx={{
                                    p: 2,
                                    borderRadius: '16px',
                                    bgcolor: '#F7F8FC',
                                    border: '1px solid #EEF1F6',
                                }}
                            >
                                <Stack spacing={1.15}>
                                    {QR_ITEMS.map((item) => {
                                        const ItemIcon = item.icon;
                                        return (
                                            <Stack key={item.label} direction="row" spacing={1.25} alignItems="center">
                                                <ItemIcon sx={{ fontSize: 18, color: '#6D3EF7' }} />
                                                <Typography sx={{ fontSize: 14, fontWeight: 600, color: TITLE }}>{item.label}</Typography>
                                            </Stack>
                                        );
                                    })}
                                </Stack>
                            </Box>

                            <Box
                                sx={{
                                    mt: 2,
                                    px: 1.75,
                                    py: 1.35,
                                    borderRadius: '12px',
                                    bgcolor: '#FFF8E8',
                                    border: '1px solid #F3E2B3',
                                }}
                            >
                                <Stack direction="row" spacing={1} alignItems="center">
                                    <LockIcon sx={{ fontSize: 16, color: '#C9A227' }} />
                                    <Typography sx={{ fontSize: 13, fontWeight: 600, color: '#8A6A1B' }}>
                                        Your data is encrypted and securely transmitted to the mobile app.
                                    </Typography>
                                </Stack>
                            </Box>
                        </Box>

                        <Box
                            sx={{
                                width: { xs: '100%', lg: 360 },
                                flexShrink: 0,
                                p: { xs: 2, md: 2.5 },
                                borderRadius: '18px',
                                bgcolor: '#F4F6FB',
                                display: 'flex',
                                flexDirection: 'column',
                                alignItems: 'center',
                                justifyContent: 'center',
                                textAlign: 'center',
                                minHeight: 420,
                            }}
                        >
                            <Box
                                sx={{
                                    width: '100%',
                                    maxWidth: 280,
                                    p: 1.5,
                                    borderRadius: '18px',
                                    bgcolor: '#FFFFFF',
                                    boxShadow: '0 8px 24px rgba(36, 22, 90, 0.06)',
                                    display: 'grid',
                                    placeItems: 'center',
                                    minHeight: 280,
                                }}
                            >
                                {isGenerating ? (
                                    <Skeleton
                                        variant="rounded"
                                        width="100%"
                                        height={248}
                                        sx={{ borderRadius: '12px' }}
                                    />
                                ) : showQr ? (
                                    <Box
                                        component="img"
                                        src={qrCode}
                                        alt="Mobile app pairing QR code"
                                        sx={{ width: '100%', height: 'auto', display: 'block' }}
                                    />
                                ) : (
                                    <Stack alignItems="center" spacing={1}>
                                        <QrCodeIcon sx={{ fontSize: 64, color: '#C5CBD8' }} />
                                        <Typography sx={{ fontSize: 13, color: MUTED, maxWidth: 180 }}>
                                            Generate a QR code to pair your mobile app.
                                        </Typography>
                                    </Stack>
                                )}
                            </Box>

                            <Button
                                variant="contained"
                                onClick={generateQrCode}
                                disabled={isGenerating}
                                startIcon={<RefreshIcon />}
                                sx={{
                                    mt: 2.25,
                                    width: '100%',
                                    maxWidth: 280,
                                    py: 1.15,
                                    borderRadius: '12px',
                                    textTransform: 'none',
                                    fontWeight: 800,
                                    fontSize: 15,
                                    bgcolor: BLUE,
                                    boxShadow: 'none',
                                    '&:hover': { bgcolor: '#1F55E8', boxShadow: 'none' },
                                }}
                            >
                                {isGenerating ? 'Generating…' : 'Generate New QR Code'}
                            </Button>

                            {showQr && (
                                <Typography sx={{ mt: 1.25, fontSize: 13, color: MUTED, fontWeight: 600 }}>
                                    This QR code will expire in{' '}
                                    <Box component="span" sx={{ color: '#E11D48', fontWeight: 800 }}>
                                        {formatCountdown(remainingMs)}
                                    </Box>
                                </Typography>
                            )}
                        </Box>
                    </Stack>
                </Box>

                <Box
                    sx={{
                        p: { xs: 2, md: 2.5 },
                        borderRadius: '20px',
                        bgcolor: '#FFFFFF',
                        border: '1px solid #E8ECF4',
                    }}
                >
                    <Stack direction="row" alignItems="flex-start" justifyContent="space-between" spacing={2}>
                        <Stack direction="row" spacing={1.5} alignItems="center">
                            <Box
                                sx={{
                                    width: 46,
                                    height: 46,
                                    borderRadius: '14px',
                                    display: 'grid',
                                    placeItems: 'center',
                                    bgcolor: '#EDE7FF',
                                    color: '#6D3EF7',
                                    flexShrink: 0,
                                }}
                            >
                                <PhoneIcon sx={{ fontSize: 24 }} />
                            </Box>
                            <Box>
                                <Typography sx={{ fontWeight: 800, fontSize: { xs: 18, md: 20 }, color: TITLE, lineHeight: 1.2 }}>
                                    Connected Devices
                                </Typography>
                                <Typography sx={{ mt: 0.4, fontSize: 13.5, color: MUTED }}>
                                    These are the devices currently registered to receive notifications for this site.
                                </Typography>
                            </Box>
                        </Stack>

                        <Button
                            onClick={() => loadStatus({ silent: true })}
                            disabled={isRefreshing}
                            startIcon={<RefreshIcon sx={{ fontSize: 16 }} />}
                            sx={{
                                flexShrink: 0,
                                textTransform: 'none',
                                fontWeight: 800,
                                fontSize: 13,
                                color: BLUE,
                                whiteSpace: 'nowrap',
                                '&:hover': { bgcolor: '#EEF4FF' },
                            }}
                        >
                            Refresh List
                        </Button>
                    </Stack>

                    {isLoading || isRefreshing ? (
                        <Stack spacing={1.25} sx={{ mt: 2 }}>
                            <DeviceCardSkeleton />
                            <DeviceCardSkeleton />
                        </Stack>
                    ) : devices.length > 0 ? (
                        <Stack spacing={1.25} sx={{ mt: 2 }}>
                            {devices.map((device, index) => (
                                <ConnectedDeviceCard
                                    key={device.id || device.uuid || index}
                                    device={device}
                                    index={index}
                                    onRemove={removeDevice}
                                    isRemoving={removingId === device.id}
                                />
                            ))}
                        </Stack>
                    ) : (
                        <Box
                            sx={{
                                mt: 2,
                                py: 5,
                                px: 2,
                                borderRadius: '14px',
                                bgcolor: '#F4F8FF',
                                border: '1.5px dashed #C9D7F5',
                                textAlign: 'center',
                            }}
                        >
                            <Stack alignItems="center" spacing={0.75}>
                                <PhoneIcon sx={{ fontSize: 28, color: '#9AA8C7' }} />
                                <Typography sx={{ fontWeight: 700, fontSize: 14, color: TITLE }}>
                                    No devices connected yet.
                                </Typography>
                                <Typography sx={{ fontSize: 13, color: MUTED }}>
                                    Scan the QR code with your mobile app to connect your first device.
                                </Typography>
                            </Stack>
                        </Box>
                    )}
                </Box>

                <Box
                    sx={{
                        p: { xs: 2, md: 2.25 },
                        borderRadius: '18px',
                        bgcolor: '#F3EEFF',
                    }}
                >
                    <Stack
                        direction={{ xs: 'column', md: 'row' }}
                        spacing={2}
                        alignItems={{ xs: 'flex-start', md: 'center' }}
                        justifyContent="space-between"
                    >
                        <Stack direction="row" spacing={1.5} alignItems="center">
                            <Box
                                sx={{
                                    width: 46,
                                    height: 46,
                                    borderRadius: '14px',
                                    display: 'grid',
                                    placeItems: 'center',
                                    bgcolor: '#E4D9FF',
                                    color: '#6D3EF7',
                                    flexShrink: 0,
                                }}
                            >
                                <HeadsetIcon sx={{ fontSize: 24 }} />
                            </Box>
                            <Box>
                                <Typography sx={{ fontWeight: 800, fontSize: { xs: 18, md: 20 }, color: TITLE, lineHeight: 1.2 }}>
                                    Need Help?
                                </Typography>
                                <Typography sx={{ mt: 0.35, fontSize: 13.5, color: MUTED }}>
                                    Check our documentation or contact support if you have any questions.
                                </Typography>
                            </Box>
                        </Stack>

                        <Stack direction={{ xs: 'column', sm: 'row' }} spacing={1.25} sx={{ width: { xs: '100%', md: 'auto' } }}>
                            <Button
                                href={DOCS_URL}
                                target="_blank"
                                rel="noopener noreferrer"
                                startIcon={<DocsIcon />}
                                sx={{
                                    textTransform: 'none',
                                    fontWeight: 800,
                                    fontSize: 13.5,
                                    color: '#6D3EF7',
                                    bgcolor: '#FFFFFF',
                                    border: '1.5px solid #D9CFFF',
                                    borderRadius: '999px',
                                    px: 2.25,
                                    py: 0.9,
                                    whiteSpace: 'nowrap',
                                    '&:hover': { bgcolor: '#F7F4FF', borderColor: '#C7B8FF' },
                                }}
                            >
                                View Documentation
                            </Button>
                            <Button
                                href={SUPPORT_URL}
                                target="_blank"
                                rel="noopener noreferrer"
                                startIcon={<ChatIcon />}
                                variant="contained"
                                sx={{
                                    textTransform: 'none',
                                    fontWeight: 800,
                                    fontSize: 13.5,
                                    bgcolor: '#6D3EF7',
                                    borderRadius: '999px',
                                    px: 2.25,
                                    py: 0.9,
                                    whiteSpace: 'nowrap',
                                    boxShadow: 'none',
                                    '&:hover': { bgcolor: '#5B2DF5', boxShadow: 'none' },
                                }}
                            >
                                Contact Support
                            </Button>
                        </Stack>
                    </Stack>
                </Box>
            </Stack>

            <Dialog open={howItWorksOpen} onClose={() => setHowItWorksOpen(false)} maxWidth="sm" fullWidth>
                <DialogTitle sx={{ fontWeight: 800, color: TITLE, pr: 6 }}>
                    How it works
                    <IconButton onClick={() => setHowItWorksOpen(false)} sx={{ position: 'absolute', right: 12, top: 12 }}>
                        <CloseIcon />
                    </IconButton>
                </DialogTitle>
                <DialogContent sx={{ pb: 3 }}>
                    <Typography sx={{ mb: 2, color: MUTED, fontSize: 14 }}>
                        Pair the License Manager mobile app with this WordPress site in a few steps.
                    </Typography>
                    <Stack spacing={1.5}>
                        {HOW_IT_WORKS_STEPS.map((step, index) => (
                            <Stack key={step} direction="row" spacing={1.5} alignItems="flex-start">
                                <Box
                                    sx={{
                                        width: 26,
                                        height: 26,
                                        borderRadius: '50%',
                                        bgcolor: '#EDE7FF',
                                        color: '#6D3EF7',
                                        display: 'grid',
                                        placeItems: 'center',
                                        fontWeight: 800,
                                        fontSize: 13,
                                        flexShrink: 0,
                                    }}
                                >
                                    {index + 1}
                                </Box>
                                <Typography sx={{ fontSize: 14, color: TITLE, fontWeight: 600, pt: 0.25 }}>{step}</Typography>
                            </Stack>
                        ))}
                    </Stack>
                </DialogContent>
            </Dialog>
        </Box>
    );
};

export default MobileApp;
