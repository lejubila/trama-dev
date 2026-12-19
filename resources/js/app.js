import demoCountdown from './alpine/demo-countdown';
import guideStore from './guide/guide';
import patchBench from './alpine/patch-bench';
import rackDnD from './alpine/rack-dnd';
import rackPhotoZoom from './alpine/rack-photo-zoom';
import roomMapDnD from './alpine/room-map-dnd';
import roomPlanEditor from './alpine/room-plan-editor';
import templatePicker from './alpine/template-picker';
import topologyGraph from './alpine/topology-graph';

document.addEventListener('alpine:init', () => {
    window.Alpine.store('guide', guideStore());
    window.Alpine.data('demoCountdown', demoCountdown);
    window.Alpine.data('patchBench', patchBench);
    window.Alpine.data('rackDnD', rackDnD);
    window.Alpine.data('rackPhotoZoom', rackPhotoZoom);
    window.Alpine.data('roomMapDnD', roomMapDnD);
    window.Alpine.data('roomPlanEditor', roomPlanEditor);
    window.Alpine.data('templatePicker', templatePicker);
    window.Alpine.data('topologyGraph', topologyGraph);
});
