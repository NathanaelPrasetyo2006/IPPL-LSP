import { DropdownMenuGroup, DropdownMenuItem, DropdownMenuLabel, DropdownMenuSeparator } from '@/components/ui/dropdown-menu';
import { UserInfo } from '@/components/user-info';
import { useMobileNavigation } from '@/hooks/use-mobile-navigation';
import { type SharedData, type User, type UserRole } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import { Check, GraduationCap, LogOut, type LucideIcon, ScanQrCode, Settings, ShieldCheck, UserCheck } from 'lucide-react';

interface UserMenuContentProps {
    user: User;
}

const PERAN_UJI: { role: UserRole; label: string; icon: LucideIcon }[] = [
    { role: 'admin', label: 'Admin LSP', icon: ShieldCheck },
    { role: 'asesor', label: 'Asesor', icon: UserCheck },
    { role: 'petugas_tuk', label: 'Petugas TUK', icon: ScanQrCode },
    { role: 'asesi', label: 'Asesi', icon: GraduationCap },
];

export function UserMenuContent({ user }: UserMenuContentProps) {
    const cleanup = useMobileNavigation();
    const { auth } = usePage<SharedData>().props;

    return (
        <>
            <DropdownMenuLabel className="p-0 font-normal">
                <div className="flex items-center gap-2 px-1 py-1.5 text-left text-sm">
                    <UserInfo user={user} showEmail={true} />
                </div>
            </DropdownMenuLabel>
            <DropdownMenuSeparator />
            {auth.akun_uji && (
                <>
                    <DropdownMenuLabel className="text-muted-foreground text-xs font-normal">Ganti peran (akun uji)</DropdownMenuLabel>
                    <DropdownMenuGroup>
                        {PERAN_UJI.map(({ role, label, icon: Icon }) => (
                            <DropdownMenuItem key={role} asChild disabled={user.role === role}>
                                <Link
                                    className="flex w-full items-center"
                                    method="post"
                                    href={route('akun-uji.peran', role)}
                                    as="button"
                                    onClick={cleanup}
                                >
                                    <Icon className="mr-2" />
                                    {label}
                                    {user.role === role && <Check className="ml-auto" />}
                                </Link>
                            </DropdownMenuItem>
                        ))}
                    </DropdownMenuGroup>
                    <DropdownMenuSeparator />
                </>
            )}
            <DropdownMenuGroup>
                <DropdownMenuItem asChild>
                    <Link className="block w-full" href={route('profile.edit')} as="button" prefetch onClick={cleanup}>
                        <Settings className="mr-2" />
                        Settings
                    </Link>
                </DropdownMenuItem>
            </DropdownMenuGroup>
            <DropdownMenuSeparator />
            <DropdownMenuItem asChild>
                <Link className="block w-full" method="post" href={route('logout')} as="button" onClick={cleanup}>
                    <LogOut className="mr-2" />
                    Log out
                </Link>
            </DropdownMenuItem>
        </>
    );
}
