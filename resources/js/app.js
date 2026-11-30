import * as tabler from "@tabler/core/dist/js/tabler.min.js";
import $ from "jquery";
import "./management-tables";
import "./alert";
import "./toastify";

import Swal from "sweetalert2";

window.Swal = Swal;
window.$ = window.jQuery = $;
window.tabler = window.tabler ?? tabler.default ?? tabler;
