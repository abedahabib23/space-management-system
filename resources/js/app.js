// Livewire bundles Alpine: one copy for the whole app (config/livewire.php turns off auto-injection).
import { Livewire, Alpine } from '../../vendor/livewire/livewire/dist/livewire.esm';
import './ui';

window.Alpine = Alpine;

Livewire.start();
